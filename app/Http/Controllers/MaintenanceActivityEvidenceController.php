<?php

namespace App\Http\Controllers;

use App\Models\MaintenanceActivityEvidence;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class MaintenanceActivityEvidenceController extends Controller
{
    use AuthorizesRequests;

    public function __invoke(MaintenanceActivityEvidence $evidence): StreamedResponse
    {
        return $this->stream($evidence, $evidence->path, $evidence->mime_type, 'evidencia');
    }

    public function thumbnail(MaintenanceActivityEvidence $evidence): StreamedResponse
    {
        if ($evidence->thumbnail_path === null) {
            abort(404, 'La miniatura no está disponible para esta fotografía.');
        }

        return $this->stream($evidence, $evidence->thumbnail_path, 'image/webp', 'miniatura');
    }

    private function stream(MaintenanceActivityEvidence $evidence, string $path, string $mimeType, string $prefix): StreamedResponse
    {
        $this->authorize('view', $evidence->activity);

        try {
            $disk = Storage::disk($evidence->disk);
            $exists = $disk->exists($path);
        } catch (Throwable) {
            abort(503, 'No fue posible consultar la fotografía. Inténtelo nuevamente.');
        }
        if (! $exists) {
            abort(404, 'La fotografía no está disponible.');
        }

        try {
            $stream = $disk->readStream($path);
        } catch (Throwable) {
            abort(503, 'No fue posible consultar la fotografía. Inténtelo nuevamente.');
        }
        if (! is_resource($stream)) {
            abort(404, 'La fotografía no está disponible.');
        }

        return response()->stream(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, [
            'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'inline; filename="'.$prefix.'-'.$evidence->id.'.'.$this->extensionFor($mimeType).'"',
            'Content-Type' => $this->safeMimeType($mimeType),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function safeMimeType(string $mimeType): string
    {
        return in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true) ? $mimeType : 'application/octet-stream';
    }

    private function extensionFor(string $mimeType): string
    {
        return match ($mimeType) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'bin',
        };
    }
}
