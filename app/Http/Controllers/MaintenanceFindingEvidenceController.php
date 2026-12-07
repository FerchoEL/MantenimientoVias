<?php

namespace App\Http\Controllers;

use App\Models\MaintenanceFindingEvidence;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class MaintenanceFindingEvidenceController extends Controller
{
    use AuthorizesRequests;

    public function __invoke(MaintenanceFindingEvidence $evidence): StreamedResponse
    {
        return $this->stream($evidence, $evidence->path, $evidence->mime_type, 'hallazgo');
    }

    public function thumbnail(MaintenanceFindingEvidence $evidence): StreamedResponse
    {
        return $this->stream($evidence, $evidence->thumbnail_path, 'image/webp', 'miniatura');
    }

    private function stream(MaintenanceFindingEvidence $evidence, string $path, string $mimeType, string $prefix): StreamedResponse
    {
        $this->authorize('view', $evidence->finding);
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
            'Content-Disposition' => 'inline; filename="'.$prefix.'-'.$evidence->id.'.webp"',
            'Content-Type' => in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true) ? $mimeType : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
