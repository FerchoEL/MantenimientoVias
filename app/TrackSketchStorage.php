<?php

namespace App;

use App\Models\Track;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class TrackSketchStorage
{
    /**
     * Store the original croquis and atomically point the track at its new object.
     *
     * Prior objects deliberately remain in storage until a retention policy is approved.
     */
    public function replace(Track $track, UploadedFile $upload): Track
    {
        $image = $this->validate($upload);
        $diskName = (string) config('maintenance.image_disk');
        $path = sprintf(
            '%s/%d/%s.%s',
            trim((string) config('maintenance.sketch.directory'), '/'),
            $track->getKey(),
            (string) Str::uuid(),
            $image['extension'],
        );

        $stream = @fopen($upload->getRealPath(), 'rb');

        if ($stream === false) {
            throw ValidationException::withMessages([
                'data.sketch_upload' => 'No fue posible leer el archivo del croquis.',
            ]);
        }

        $stage = 'storage';
        $committed = false;
        try {
            $stored = Storage::disk($diskName)->put($path, $stream, ['visibility' => 'private']);
            if (! $stored) {
                throw new RuntimeException('El proveedor no confirmó la escritura.');
            }
            $stage = 'reference';
            $storedTrack = DB::transaction(function () use ($track, $diskName, $path): Track {
                /** @var Track $lockedTrack */
                $lockedTrack = Track::query()->lockForUpdate()->findOrFail($track->getKey());
                $saved = $lockedTrack->forceFill([
                    'sketch_disk' => $diskName,
                    'sketch_path' => $path,
                ])->save();

                if (! $saved) {
                    throw new RuntimeException('El modelo rechazó guardar la referencia.');
                }
                $lockedTrack->refresh();
                if ($lockedTrack->sketch_disk !== $diskName || $lockedTrack->sketch_path !== $path) {
                    throw new RuntimeException('La referencia del croquis no quedó registrada.');
                }

                return $lockedTrack;
            });
            $committed = true;

            return $storedTrack;
        } catch (Throwable $exception) {
            Log::error('track_sketch.failed', ['stage' => $stage, 'track_id' => $track->getKey(), 'exception_class' => $exception::class, 'connection' => $track->getConnection()->getName(), 'database_fingerprint' => hash('sha256', $track->getConnection()->getDatabaseName())]);
            if (! $committed) {
                $this->deleteIfUnreferenced($diskName, $path);
            }

            throw ValidationException::withMessages(['data.sketch_upload' => $stage === 'storage'
                ? 'No fue posible almacenar el croquis. Inténtelo nuevamente.'
                : 'No fue posible registrar la referencia del croquis. Inténtelo nuevamente.']);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /**
     * Validate an upload before a Track is created or updated.
     *
     * @return array{extension: string, mime: string, width: int, height: int}
     */
    public function validate(UploadedFile $upload): array
    {
        return $this->inspect($upload);
    }

    /**
     * Remove a newly created Track only when its croquis attachment failed.
     */
    public function discardUnfinishedTrack(Track $track): void
    {
        if (! $track->wasRecentlyCreated) {
            throw new RuntimeException('La compensación solo admite la vía creada por esta operación.');
        }

        DB::transaction(function () use ($track): void {
            /** @var Track|null $lockedTrack */
            $lockedTrack = Track::query()->lockForUpdate()->find($track->getKey());

            if ($lockedTrack === null) {
                return;
            }
            if (filled($lockedTrack->sketch_disk)
                || filled($lockedTrack->sketch_path)
                || $lockedTrack->sections()->exists()) {
                throw new RuntimeException('La vía tiene referencias y no se puede compensar.');
            }

            $lockedTrack->delete();
        });
    }

    /**
     * @return array{extension: string, mime: string, width: int, height: int}
     */
    private function inspect(UploadedFile $upload): array
    {
        $path = $upload->getRealPath();
        $size = $upload->getSize();
        $maximumBytes = (int) config('maintenance.sketch.max_upload_kilobytes') * 1024;

        if ($path === false || $size === false || $size < 1) {
            throw ValidationException::withMessages([
                'data.sketch_upload' => 'El archivo del croquis está vacío o no se puede leer.',
            ]);
        }

        if ($size > $maximumBytes) {
            throw ValidationException::withMessages([
                'data.sketch_upload' => 'El croquis no puede superar '.config('maintenance.sketch.max_upload_kilobytes').' KB.',
            ]);
        }

        $dimensions = @getimagesize($path);

        if ($dimensions === false || ! isset($dimensions[0], $dimensions[1], $dimensions['mime'])) {
            throw ValidationException::withMessages([
                'data.sketch_upload' => 'El archivo no es una imagen válida de croquis.',
            ]);
        }

        $width = (int) $dimensions[0];
        $height = (int) $dimensions[1];
        $maximumPixels = (int) config('maintenance.sketch.max_pixels');

        if ($width < 1 || $height < 1 || $width * $height > $maximumPixels) {
            throw ValidationException::withMessages([
                'data.sketch_upload' => 'Las dimensiones del croquis exceden el límite permitido.',
            ]);
        }

        $imageMime = (string) $dimensions['mime'];
        $contentMime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $extensions = [
            'image/jpeg' => ['jpg', 'jpeg'],
            'image/png' => ['png'],
            'image/webp' => ['webp'],
        ];

        if (! isset($extensions[$imageMime]) || $contentMime !== $imageMime) {
            throw ValidationException::withMessages([
                'data.sketch_upload' => 'El tipo real del croquis debe ser JPEG, PNG o WebP.',
            ]);
        }

        $extension = strtolower($upload->getClientOriginalExtension());

        if (! in_array($extension, $extensions[$imageMime], true)) {
            throw ValidationException::withMessages([
                'data.sketch_upload' => 'La extensión del croquis no corresponde con su contenido.',
            ]);
        }

        return [
            'extension' => $extension === 'jpeg' ? 'jpg' : $extension,
            'mime' => $imageMime,
            'width' => $width,
            'height' => $height,
        ];
    }

    private function deleteIfUnreferenced(string $diskName, string $path): void
    {
        try {
            if (Track::query()->where('sketch_disk', $diskName)->where('sketch_path', $path)->exists()) {
                return;
            }
            if (! Storage::disk($diskName)->delete($path)) {
                throw new RuntimeException('Limpieza no confirmada.');
            }
        } catch (Throwable $exception) {
            Log::warning('track_sketch.cleanup_failed', ['disk' => $diskName, 'path' => $path, 'exception_class' => $exception::class]);
        }
    }
}
