<?php

namespace App\Http\Controllers;

use App\Models\Track;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class TrackSketchController extends Controller
{
    use AuthorizesRequests;

    public function __invoke(Track $track): StreamedResponse
    {
        $this->authorize('view', $track);

        if (blank($track->sketch_disk) || blank($track->sketch_path)) {
            abort(404);
        }

        try {
            $stream = Storage::disk($track->sketch_disk)->readStream($track->sketch_path);
        } catch (Throwable $exception) {
            Log::error('track_sketch.read_failed', ['track_id' => $track->getKey(), 'exception_class' => $exception::class]);
            abort(503, 'No fue posible consultar el croquis. Inténtelo nuevamente.');
        }

        if (! is_resource($stream)) {
            abort(404, 'El archivo del croquis no está disponible.');
        }

        return response()->stream(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, [
            'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'inline; filename="croquis-via-'.$track->getKey().'.'.pathinfo($track->sketch_path, PATHINFO_EXTENSION).'"',
            'Content-Type' => $this->mimeTypeFor($track->sketch_path),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function mimeTypeFor(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'application/octet-stream',
        };
    }
}
