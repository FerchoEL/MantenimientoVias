<?php

namespace App;

use App\Models\MaintenanceFinding;
use App\Models\MaintenanceFindingEvidence;
use App\Models\MaintenanceService;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class MaintenanceFindingEvidenceUpload
{
    /** @param array<int, UploadedFile> $uploads */
    public function upload(User $actor, int $serviceId, int $findingId, array $uploads): Collection
    {
        $files = $this->inspect($uploads);
        $disk = $this->configuredDisk();
        $storedPaths = [];

        try {
            return DB::transaction(function () use ($actor, $serviceId, $findingId, $files, $disk, &$storedPaths): Collection {
                $service = MaintenanceService::query()->lockForUpdate()->findOrFail($serviceId);
                $authenticatedActor = User::query()->findOrFail($actor->id);
                Gate::forUser($authenticatedActor)->authorize('operate', [$service, 'maintenance.finding.create']);
                $finding = $service->findings()->lockForUpdate()->findOrFail($findingId);
                $this->assertFindingCanReceiveEvidence($authenticatedActor, $service, $finding);
                $this->assertCapacity($finding, count($files));

                $evidences = new Collection;
                foreach ($files as $file) {
                    $paths = app(MaintenanceFindingEvidencePath::class);
                    $path = $paths->forFinding($finding, 'webp');
                    $thumbnailPath = $paths->thumbnailFor($path, $finding);
                    $storedPaths[] = $path;
                    $storedPaths[] = $thumbnailPath;
                    $this->store($disk, $path, $file['path']);
                    $this->store($disk, $thumbnailPath, $file['thumbnail_path']);
                    $evidences->push(MaintenanceFindingEvidence::create([
                        'maintenance_finding_id' => $finding->id,
                        'uploaded_by' => $authenticatedActor->id,
                        'disk' => $disk,
                        'path' => $path,
                        'thumbnail_path' => $thumbnailPath,
                        'original_name' => $file['original_name'],
                        'mime_type' => 'image/webp',
                        'size_bytes' => $file['size_bytes'],
                        'width' => $file['width'],
                        'height' => $file['height'],
                        'sort_order' => $finding->evidences()->count(),
                    ]));
                }

                return $evidences;
            });
        } catch (ValidationException|AuthorizationException|ModelNotFoundException $exception) {
            $this->removeStoredPaths($disk, $storedPaths);

            throw $exception;
        } catch (Throwable) {
            $this->removeStoredPaths($disk, $storedPaths);

            throw ValidationException::withMessages(['photos' => 'No fue posible guardar las fotografías. Inténtelo nuevamente.']);
        } finally {
            $this->removeTemporaryFiles($files);
        }
    }

    /** @param array<int, UploadedFile> $uploads
     * @return list<array{path: string, thumbnail_path: string, temporary_paths: list<string>, original_name: string, size_bytes: int, width: int, height: int}>
     */
    private function inspect(array $uploads): array
    {
        if (count($uploads) < 1 || count($uploads) > (int) config('maintenance.finding_evidence.max_files')) {
            throw ValidationException::withMessages(['photos' => 'Seleccione entre una y '.config('maintenance.finding_evidence.max_files').' fotografías.']);
        }

        $files = [];
        try {
            foreach ($uploads as $upload) {
                if (! $upload instanceof UploadedFile) {
                    throw ValidationException::withMessages(['photos' => 'Seleccione fotografías válidas.']);
                }
                $files[] = $this->inspectFile($upload);
            }

            return $files;
        } catch (Throwable $exception) {
            $this->removeTemporaryFiles($files);

            throw $exception;
        }
    }

    /** @return array{path: string, thumbnail_path: string, temporary_paths: list<string>, original_name: string, size_bytes: int, width: int, height: int} */
    private function inspectFile(UploadedFile $upload): array
    {
        $path = $upload->getRealPath();
        $size = $upload->getSize();
        if ($path === false || $size === false || $size < 1 || $size > (int) config('maintenance.evidence.max_upload_kilobytes') * 1024) {
            throw ValidationException::withMessages(['photos' => 'Cada fotografía puede pesar como máximo 10 MiB.']);
        }
        $dimensions = @getimagesize($path);
        $contentMime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $extensions = ['image/jpeg' => ['jpg', 'jpeg'], 'image/png' => ['png'], 'image/webp' => ['webp']];
        if ($dimensions === false || ! isset($dimensions['mime'], $extensions[$dimensions['mime']]) || $contentMime !== $dimensions['mime']) {
            throw ValidationException::withMessages(['photos' => 'Cada archivo debe ser una imagen JPEG, PNG o WebP válida.']);
        }
        if (! in_array(strtolower($upload->getClientOriginalExtension()), $extensions[$dimensions['mime']], true)) {
            throw ValidationException::withMessages(['photos' => 'La extensión de cada fotografía debe corresponder con su contenido.']);
        }

        $normalized = null;
        try {
            $normalized = app(MaintenanceActivityEvidenceImageNormalizer::class)->normalize($path, $dimensions['mime']);
            $optimized = app(MaintenanceActivityEvidenceImageOptimizer::class)->optimize($normalized['path'], $normalized['mime_type']);
        } catch (Throwable) {
            if ($normalized !== null && $normalized['temporary_path'] !== null && is_file($normalized['temporary_path'])) {
                @unlink($normalized['temporary_path']);
            }

            throw ValidationException::withMessages(['photos' => 'Cada fotografía debe tener dimensiones técnicas válidas y una orientación procesable.']);
        }

        return [
            'path' => $optimized['path'], 'thumbnail_path' => $optimized['thumbnail_path'],
            'temporary_paths' => array_values(array_filter([$normalized['temporary_path'], $optimized['path'], $optimized['thumbnail_path']])),
            'original_name' => $upload->getClientOriginalName(), 'size_bytes' => $optimized['size_bytes'],
            'width' => $optimized['width'], 'height' => $optimized['height'],
        ];
    }

    private function assertFindingCanReceiveEvidence(User $actor, MaintenanceService $service, MaintenanceFinding $finding): void
    {
        $period = $finding->period()->lockForUpdate()->firstOrFail();
        if ($period->maintenance_service_id !== $service->id || $period->status !== MaintenancePeriodStatus::Open) {
            throw ValidationException::withMessages(['photos' => 'El Periodo del hallazgo no admite nuevas fotografías.']);
        }
        if ($actor->hasRole('Supervisor', 'web') && ! $service->supervisorAssignments()->where('user_id', $actor->id)->where('active', true)
            ->whereDate('start_date', '<=', $finding->detected_at)->where(fn (Builder $query): Builder => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $finding->detected_at))->exists()) {
            throw ValidationException::withMessages(['photos' => 'El hallazgo debe estar dentro de una asignación vigente del Supervisor.']);
        }
    }

    private function assertCapacity(MaintenanceFinding $finding, int $incoming): void
    {
        if ($finding->evidences()->count() + $incoming > (int) config('maintenance.finding_evidence.max_files')) {
            throw ValidationException::withMessages(['photos' => 'Este hallazgo permite un máximo de '.config('maintenance.finding_evidence.max_files').' fotografías.']);
        }
    }

    private function configuredDisk(): string
    {
        $disk = (string) config('maintenance.finding_evidence.disk');
        if ($disk === '' || ($disk === 'gcs' && blank(config('filesystems.disks.gcs.bucket')))) {
            throw ValidationException::withMessages(['photos' => 'El almacenamiento de evidencias configurado no está disponible.']);
        }

        return $disk;
    }

    private function store(string $disk, string $path, string $sourcePath): void
    {
        $stream = @fopen($sourcePath, 'rb');
        if ($stream === false) {
            throw new RuntimeException('No fue posible leer la fotografía.');
        }
        try {
            if (! Storage::disk($disk)->put($path, $stream, ['visibility' => 'private'])) {
                throw new RuntimeException('El proveedor no confirmó el almacenamiento.');
            }
        } finally {
            fclose($stream);
        }
    }

    /** @param list<string> $paths */
    private function removeStoredPaths(string $disk, array $paths): void
    {
        foreach ($paths as $path) {
            try {
                Storage::disk($disk)->delete($path);
            } catch (Throwable) {
            }
        }
    }

    /** @param list<array{temporary_paths: list<string>}> $files */
    private function removeTemporaryFiles(array $files): void
    {
        foreach ($files as $file) {
            foreach ($file['temporary_paths'] as $path) {
                if (is_file($path)) {
                    @unlink($path);
                }
            }
        }
    }
}
