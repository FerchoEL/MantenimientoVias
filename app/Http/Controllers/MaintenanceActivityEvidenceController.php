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
        $this->authorize('view', $evidence->activity);

        try {
            $stream = Storage::disk($evidence->disk)->readStream($evidence->path);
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
            'Content-Disposition' => 'inline; filename="evidencia-'.$evidence->id.'.'.$this->extensionFor($evidence->mime_type).'"',
            'Content-Type' => $this->safeMimeType($evidence->mime_type),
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
