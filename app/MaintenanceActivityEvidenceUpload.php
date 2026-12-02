<?php

namespace App;

use App\Models\MaintenanceActivity;
use App\Models\MaintenanceActivityEvidence;
use App\Models\MaintenanceActivityProgress;
use App\Models\MaintenancePeriod;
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

class MaintenanceActivityEvidenceUpload
{
    /** @param array<int, UploadedFile> $uploads */
    public function upload(User $actor, int $serviceId, int $activityId, int $progressId, array $uploads): Collection
    {
        $files = $this->inspect($uploads);
        $disk = $this->configuredDisk();
        $storedPaths = [];

        try {
            return DB::transaction(function () use ($actor, $serviceId, $activityId, $progressId, $files, $disk, &$storedPaths): Collection {
                $service = MaintenanceService::query()->lockForUpdate()->findOrFail($serviceId);
                $authenticatedActor = User::query()->findOrFail($actor->id);
                Gate::forUser($authenticatedActor)->authorize('operate', [$service, 'maintenance.activity.create']);

                $activity = $service->activities()->lockForUpdate()->findOrFail($activityId);
                $progress = $activity->progresses()->lockForUpdate()->findOrFail($progressId);
                $period = MaintenancePeriod::query()->lockForUpdate()->findOrFail($progress->maintenance_period_id);
                $this->assertProgressCanReceiveEvidence($authenticatedActor, $service, $activity, $progress, $period);
                $this->assertCapacity($activity, $progress, count($files));

                $evidences = new Collection;
                foreach ($files as $file) {
                    $pathService = app(MaintenanceActivityEvidencePath::class);
                    $path = $pathService->forProgress($progress, 'webp');
                    $thumbnailPath = $pathService->thumbnailFor($path, $progress);
                    $storedPaths[] = $path;
                    $storedPaths[] = $thumbnailPath;
                    $this->store($disk, $path, $file['path']);
                    $this->store($disk, $thumbnailPath, $file['thumbnail_path']);

                    $evidences->push(MaintenanceActivityEvidence::create([
                        'maintenance_activity_id' => $activity->id,
                        'maintenance_activity_progress_id' => $progress->id,
                        'uploaded_by' => $authenticatedActor->id,
                        'disk' => $disk,
                        'path' => $path,
                        'thumbnail_path' => $thumbnailPath,
                        'original_name' => $file['original_name'],
                        'mime_type' => $file['mime_type'],
                        'size_bytes' => $file['size_bytes'],
                        'width' => $file['width'],
                        'height' => $file['height'],
                        'sort_order' => $progress->evidences()->count(),
                    ]));
                }

                return $evidences;
            });
        } catch (ValidationException $exception) {
            $this->removeStoredPaths($disk, $storedPaths);

            throw $exception;
        } catch (AuthorizationException $exception) {
            $this->removeStoredPaths($disk, $storedPaths);

            throw $exception;
        } catch (ModelNotFoundException $exception) {
            $this->removeStoredPaths($disk, $storedPaths);

            throw $exception;
        } catch (Throwable $exception) {
            $this->removeStoredPaths($disk, $storedPaths);

            throw ValidationException::withMessages([
                'photos' => 'No fue posible guardar las fotografías. Inténtelo nuevamente.',
            ]);
        } finally {
            $this->removeTemporaryFiles($files);
        }
    }

    /**
     * @param  array<int, UploadedFile>  $uploads
     * @return list<array{path: string, thumbnail_path: string, temporary_paths: list<string>, original_name: string, mime_type: string, size_bytes: int, width: int, height: int}>
     */
    private function inspect(array $uploads): array
    {
        if (count($uploads) < 1 || count($uploads) > 2) {
            throw ValidationException::withMessages(['photos' => 'Seleccione entre una y dos fotografías.']);
        }
        foreach ($uploads as $upload) {
            if (! $upload instanceof UploadedFile) {
                throw ValidationException::withMessages(['photos' => 'Seleccione fotografías válidas.']);
            }
        }

        $files = [];

        try {
            foreach ($uploads as $upload) {
                $files[] = $this->inspectFile($upload);
            }

            return $files;
        } catch (Throwable $exception) {
            $this->removeTemporaryFiles($files);

            throw $exception;
        }
    }

    /**
     * @return array{path: string, thumbnail_path: string, temporary_paths: list<string>, original_name: string, mime_type: string, size_bytes: int, width: int, height: int}
     */
    private function inspectFile(UploadedFile $upload): array
    {
        $path = $upload->getRealPath();
        $size = $upload->getSize();
        $maximumBytes = (int) config('maintenance.evidence.max_upload_kilobytes') * 1024;
        if ($path === false || $size === false || $size < 1) {
            throw ValidationException::withMessages(['photos' => 'Una fotografía está vacía o no se puede leer.']);
        }
        if ($size > $maximumBytes) {
            throw ValidationException::withMessages(['photos' => 'Cada fotografía puede pesar como máximo 10 MiB.']);
        }

        $dimensions = @getimagesize($path);
        $contentMime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $extensions = [
            'image/jpeg' => ['jpg', 'jpeg'],
            'image/png' => ['png'],
            'image/webp' => ['webp'],
        ];
        if ($dimensions === false || ! isset($dimensions[0], $dimensions[1], $dimensions['mime'])
            || ! isset($extensions[$dimensions['mime']]) || $contentMime !== $dimensions['mime']) {
            throw ValidationException::withMessages(['photos' => 'Cada archivo debe ser una imagen JPEG, PNG o WebP válida.']);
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

        $extension = strtolower($upload->getClientOriginalExtension());
        if (! in_array($extension, $extensions[$dimensions['mime']], true)) {
            throw ValidationException::withMessages(['photos' => 'La extensión de cada fotografía debe corresponder con su contenido.']);
        }

        return [
            'path' => $optimized['path'],
            'thumbnail_path' => $optimized['thumbnail_path'],
            'temporary_paths' => array_values(array_filter([$normalized['temporary_path'], $optimized['path'], $optimized['thumbnail_path']])),
            'original_name' => $upload->getClientOriginalName(),
            'mime_type' => 'image/webp',
            'size_bytes' => $optimized['size_bytes'],
            'width' => $optimized['width'],
            'height' => $optimized['height'],
        ];
    }

    private function assertProgressCanReceiveEvidence(User $actor, MaintenanceService $service, MaintenanceActivity $activity, MaintenanceActivityProgress $progress, MaintenancePeriod $period): void
    {
        if ($period->maintenance_service_id !== $service->id || $progress->maintenance_activity_id !== $activity->id) {
            throw ValidationException::withMessages(['maintenance_activity_progress_id' => 'El avance debe pertenecer a la actividad y Servicio seleccionados.']);
        }
        if ($period->status !== MaintenancePeriodStatus::Open) {
            throw ValidationException::withMessages(['maintenance_activity_progress_id' => 'No se pueden agregar fotografías a un avance de un periodo cerrado.']);
        }
        if ($actor->hasRole('Supervisor', 'web') && ! $service->supervisorAssignments()
            ->where('user_id', $actor->id)
            ->where('active', true)
            ->whereDate('start_date', '<=', $progress->execution_date)
            ->where(fn (Builder $query): Builder => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $progress->execution_date))
            ->exists()) {
            throw ValidationException::withMessages(['maintenance_activity_progress_id' => 'El avance debe estar dentro de una asignación vigente del Supervisor.']);
        }
    }

    private function assertCapacity(MaintenanceActivity $activity, MaintenanceActivityProgress $progress, int $incoming): void
    {
        $progressCount = $progress->evidences()->count();
        if ($progressCount + $incoming > 2) {
            throw ValidationException::withMessages(['photos' => 'Este avance permite un máximo de 2 fotografías.']);
        }

        $activityCount = $activity->evidences()->count();
        if ($activityCount + $incoming > 4) {
            throw ValidationException::withMessages(['photos' => 'Esta actividad permite un máximo de 4 fotografías en total.']);
        }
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
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    private function configuredDisk(): string
    {
        $disk = (string) config('maintenance.evidence.disk');
        if ($disk === '') {
            throw ValidationException::withMessages([
                'photos' => 'El almacenamiento de evidencias configurado no está disponible.',
            ]);
        }

        if ($disk === 'gcs' && blank(config('filesystems.disks.gcs.bucket'))) {
            throw ValidationException::withMessages([
                'photos' => 'El almacenamiento GCS de evidencias requiere un bucket configurado.',
            ]);
        }

        return $disk;
    }

    /** @param list<string> $paths */
    private function removeStoredPaths(string $disk, array $paths): void
    {
        foreach ($paths as $path) {
            try {
                Storage::disk($disk)->delete($path);
            } catch (Throwable) {
                // A future retention process can reconcile a provider failure without removing historical files.
            }
        }
    }

    /** @param list<array{temporary_paths: list<string>}> $files */
    private function removeTemporaryFiles(array $files): void
    {
        foreach ($files as $file) {
            foreach ($file['temporary_paths'] as $temporaryPath) {
                if (is_file($temporaryPath)) {
                    @unlink($temporaryPath);
                }
            }
        }
    }
}
