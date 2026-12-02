<?php

namespace App;

use RuntimeException;
use Throwable;

class MaintenanceActivityEvidenceImageOptimizer
{
    /**
     * @return array{path: string, thumbnail_path: string, size_bytes: int, width: int, height: int}
     */
    public function optimize(string $path, string $mimeType): array
    {
        $sourceDimensions = $this->dimensions($path, $mimeType);
        $this->assertWebpSupport();
        $this->assertMemoryAvailable($sourceDimensions['width'], $sourceDimensions['height']);
        if ($mimeType === 'image/webp' && $this->isAnimatedWebp($path)) {
            throw new RuntimeException('No se admiten fotografías WebP animadas.');
        }

        $source = $this->decode($path, $mimeType);
        $mainPath = null;
        $thumbnailPath = null;
        $main = null;
        $thumbnail = null;

        try {
            $main = $this->resize($source, $sourceDimensions['width'], $sourceDimensions['height'], (int) config('maintenance.evidence.main_max_side'));
            $mainPath = $this->temporaryPath();
            $this->encodeWebp($main, $mainPath, (int) config('maintenance.evidence.main_webp_quality'));
            $mainDimensions = $this->dimensions($mainPath, 'image/webp');
            imagedestroy($main);
            $main = null;

            $thumbnail = $this->resize($source, $sourceDimensions['width'], $sourceDimensions['height'], (int) config('maintenance.evidence.thumbnail_max_side'));
            $thumbnailPath = $this->temporaryPath();
            $this->encodeWebp($thumbnail, $thumbnailPath, (int) config('maintenance.evidence.thumbnail_webp_quality'));
            $this->dimensions($thumbnailPath, 'image/webp');
            imagedestroy($thumbnail);
            $thumbnail = null;

            return [
                'path' => $mainPath,
                'thumbnail_path' => $thumbnailPath,
                'size_bytes' => $this->size($mainPath),
                'width' => $mainDimensions['width'],
                'height' => $mainDimensions['height'],
            ];
        } catch (Throwable $exception) {
            foreach ([$mainPath, $thumbnailPath] as $temporaryPath) {
                if ($temporaryPath !== null && is_file($temporaryPath)) {
                    @unlink($temporaryPath);
                }
            }

            throw $exception;
        } finally {
            if ($main instanceof \GdImage) {
                imagedestroy($main);
            }

            if ($thumbnail instanceof \GdImage) {
                imagedestroy($thumbnail);
            }

            imagedestroy($source);
        }
    }

    /** @return array{width: int, height: int} */
    private function dimensions(string $path, string $expectedMimeType): array
    {
        $dimensions = @getimagesize($path);
        $contentMime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if ($dimensions === false || ! isset($dimensions[0], $dimensions[1], $dimensions['mime'])
            || $dimensions['mime'] !== $expectedMimeType || $contentMime !== $expectedMimeType
            || $dimensions[0] < 1 || $dimensions[1] < 1) {
            throw new RuntimeException('La fotografía optimizada no es una imagen WebP válida.');
        }

        return ['width' => (int) $dimensions[0], 'height' => (int) $dimensions[1]];
    }

    private function assertWebpSupport(): void
    {
        if (! function_exists('imagewebp') || ! function_exists('imagecreatefromwebp')) {
            throw new RuntimeException('El servidor no dispone de soporte GD para convertir fotografías a WebP.');
        }
    }

    private function assertMemoryAvailable(int $width, int $height): void
    {
        $limit = $this->memoryLimitInBytes((string) ini_get('memory_limit'));
        if ($limit === null) {
            return;
        }

        $mainScale = min(1, (int) config('maintenance.evidence.main_max_side') / max($width, $height));
        $mainPixels = (int) round($width * $mainScale) * (int) round($height * $mainScale);
        $thumbnailScale = min(1, (int) config('maintenance.evidence.thumbnail_max_side') / max($width, $height));
        $thumbnailPixels = (int) round($width * $thumbnailScale) * (int) round($height * $thumbnailScale);
        $estimatedBytes = ($width * $height * 8) + ($mainPixels * 8) + ($thumbnailPixels * 8);

        if (memory_get_usage(true) + $estimatedBytes > $limit) {
            throw new RuntimeException('La fotografía requiere más memoria de la disponible para optimizarse.');
        }
    }

    private function memoryLimitInBytes(string $limit): ?int
    {
        $limit = trim($limit);
        if ($limit === '-1') {
            return null;
        }

        if (! preg_match('/^(?<value>\d+)\s*(?<unit>[KMG]?)$/i', $limit, $matches)) {
            return 0;
        }

        $multiplier = match (strtoupper($matches['unit'])) {
            'G' => 1024 * 1024 * 1024,
            'M' => 1024 * 1024,
            'K' => 1024,
            default => 1,
        };

        return (int) $matches['value'] * $multiplier;
    }

    private function decode(string $path, string $mimeType): \GdImage
    {
        $image = match ($mimeType) {
            'image/jpeg' => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($path) : false,
            'image/png' => function_exists('imagecreatefrompng') ? @imagecreatefrompng($path) : false,
            'image/webp' => @imagecreatefromwebp($path),
            default => false,
        };
        if ($image === false) {
            throw new RuntimeException('No fue posible decodificar la fotografía para optimizarla.');
        }

        return $image;
    }

    private function resize(\GdImage $source, int $sourceWidth, int $sourceHeight, int $maximumSide): \GdImage
    {
        if ($maximumSide < 1) {
            throw new RuntimeException('La resolución máxima configurada para fotografías debe ser positiva.');
        }

        $scale = min(1, $maximumSide / max($sourceWidth, $sourceHeight));
        $width = max(1, (int) round($sourceWidth * $scale));
        $height = max(1, (int) round($sourceHeight * $scale));
        $target = imagecreatetruecolor($width, $height);
        if ($target === false) {
            throw new RuntimeException('No fue posible reservar memoria para optimizar la fotografía.');
        }

        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));
        if (! imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, $sourceWidth, $sourceHeight)) {
            imagedestroy($target);

            throw new RuntimeException('No fue posible redimensionar la fotografía.');
        }

        return $target;
    }

    private function encodeWebp(\GdImage $image, string $path, int $quality): void
    {
        if ($quality < 0 || $quality > 100 || ! @imagewebp($image, $path, $quality)) {
            throw new RuntimeException('No fue posible generar la fotografía WebP optimizada.');
        }
    }

    private function temporaryPath(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'maintenance-webp-');
        if ($path === false) {
            throw new RuntimeException('No fue posible preparar el archivo temporal de la fotografía.');
        }

        return $path;
    }

    private function size(string $path): int
    {
        $size = filesize($path);
        if ($size === false || $size < 1) {
            throw new RuntimeException('No fue posible leer la fotografía WebP optimizada.');
        }

        return $size;
    }

    private function isAnimatedWebp(string $path): bool
    {
        $stream = @fopen($path, 'rb');
        if ($stream === false) {
            throw new RuntimeException('No fue posible leer la fotografía WebP.');
        }

        try {
            $header = fread($stream, 12);
            if ($header === false || strlen($header) !== 12 || substr($header, 0, 4) !== 'RIFF' || substr($header, 8, 4) !== 'WEBP') {
                throw new RuntimeException('La fotografía WebP no tiene una estructura válida.');
            }

            while (! feof($stream)) {
                $chunk = fread($stream, 8);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                if (strlen($chunk) !== 8) {
                    throw new RuntimeException('La fotografía WebP tiene una estructura incompleta.');
                }
                if (substr($chunk, 0, 4) === 'ANIM' || substr($chunk, 0, 4) === 'ANMF') {
                    return true;
                }
                $length = unpack('Vlength', substr($chunk, 4, 4));
                if ($length === false || fseek($stream, $length['length'] + ($length['length'] % 2), SEEK_CUR) !== 0) {
                    throw new RuntimeException('La fotografía WebP tiene una estructura inválida.');
                }
            }

            return false;
        } finally {
            fclose($stream);
        }
    }
}
