<?php

namespace App;

use RuntimeException;
use Throwable;

class MaintenanceActivityEvidenceImageNormalizer
{
    /**
     * @return array{path: string, temporary_path: ?string, mime_type: string, size_bytes: int, width: int, height: int}
     */
    public function normalize(string $path, string $mimeType): array
    {
        $dimensions = $this->dimensions($path, $mimeType);
        $orientation = $this->orientation($path, $mimeType);

        if ($orientation === 1) {
            return [
                'path' => $path,
                'temporary_path' => null,
                'mime_type' => $mimeType,
                'size_bytes' => $this->size($path),
                'width' => $dimensions['width'],
                'height' => $dimensions['height'],
            ];
        }

        if (! function_exists('imagecreatefromjpeg') || ! function_exists('imagejpeg') || ! function_exists('imagerotate') || ! function_exists('imageflip')) {
            throw new RuntimeException('El servidor no puede normalizar la orientación de esta fotografía.');
        }

        $source = @imagecreatefromjpeg($path);
        if ($source === false) {
            throw new RuntimeException('No fue posible decodificar la fotografía para normalizar su orientación.');
        }

        $normalized = null;
        $temporaryPath = null;

        try {
            $normalized = $this->applyOrientation($source, $orientation);
            $temporaryPath = tempnam(sys_get_temp_dir(), 'maintenance-evidence-');
            if ($temporaryPath === false || ! @imagejpeg($normalized, $temporaryPath, 100)) {
                throw new RuntimeException('No fue posible normalizar la orientación de la fotografía.');
            }

            $normalizedDimensions = $this->dimensions($temporaryPath, 'image/jpeg');

            return [
                'path' => $temporaryPath,
                'temporary_path' => $temporaryPath,
                'mime_type' => 'image/jpeg',
                'size_bytes' => $this->size($temporaryPath),
                'width' => $normalizedDimensions['width'],
                'height' => $normalizedDimensions['height'],
            ];
        } catch (Throwable $exception) {
            if ($temporaryPath !== null && is_file($temporaryPath)) {
                @unlink($temporaryPath);
            }

            throw $exception;
        } finally {
            if ($normalized !== null && $normalized !== $source) {
                imagedestroy($normalized);
            }
            imagedestroy($source);
        }
    }

    private function orientation(string $path, string $mimeType): int
    {
        if ($mimeType !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return 1;
        }

        $metadata = @exif_read_data($path, 'IFD0', true, false);
        $orientation = $metadata['IFD0']['Orientation'] ?? null;

        return is_int($orientation) && $orientation >= 1 && $orientation <= 8 ? $orientation : 1;
    }

    /** @return array{width: int, height: int} */
    private function dimensions(string $path, string $expectedMimeType): array
    {
        $dimensions = @getimagesize($path);
        $contentMime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if ($dimensions === false || ! isset($dimensions[0], $dimensions[1], $dimensions['mime'])
            || $dimensions['mime'] !== $expectedMimeType || $contentMime !== $expectedMimeType
            || $dimensions[0] < 1 || $dimensions[1] < 1) {
            throw new RuntimeException('La fotografía normalizada no es una imagen válida.');
        }

        $this->assertPixelLimit((int) $dimensions[0], (int) $dimensions[1]);

        return ['width' => (int) $dimensions[0], 'height' => (int) $dimensions[1]];
    }

    private function assertPixelLimit(int $width, int $height): void
    {
        $maximumPixels = (int) config('maintenance.evidence.max_pixels');
        if ($maximumPixels < 1 || $width > intdiv($maximumPixels, $height)) {
            throw new RuntimeException('La fotografía excede las dimensiones técnicas permitidas.');
        }
    }

    private function size(string $path): int
    {
        $size = filesize($path);
        if ($size === false || $size < 1) {
            throw new RuntimeException('No fue posible leer la fotografía normalizada.');
        }

        return $size;
    }

    private function applyOrientation(\GdImage $source, int $orientation): \GdImage
    {
        return match ($orientation) {
            2 => $this->flip($source, IMG_FLIP_HORIZONTAL),
            3 => $this->rotate($source, 180),
            4 => $this->flip($source, IMG_FLIP_VERTICAL),
            5 => $this->rotate($this->flip($source, IMG_FLIP_HORIZONTAL), 90),
            6 => $this->rotate($source, -90),
            7 => $this->rotate($this->flip($source, IMG_FLIP_HORIZONTAL), -90),
            8 => $this->rotate($source, 90),
            default => $source,
        };
    }

    private function flip(\GdImage $image, int $mode): \GdImage
    {
        if (! imageflip($image, $mode)) {
            throw new RuntimeException('No fue posible normalizar la orientación de la fotografía.');
        }

        return $image;
    }

    private function rotate(\GdImage $image, int $angle): \GdImage
    {
        $rotated = imagerotate($image, $angle, 0);
        if ($rotated === false) {
            throw new RuntimeException('No fue posible normalizar la orientación de la fotografía.');
        }

        return $rotated;
    }
}
