<?php

namespace App;

use App\Models\MaintenanceFinding;
use Illuminate\Support\Str;
use InvalidArgumentException;

class MaintenanceFindingEvidencePath
{
    public function forFinding(MaintenanceFinding $finding, string $extension): string
    {
        return $this->directoryFor($finding).'/'.Str::uuid().'.'.$this->normalizeExtension($extension);
    }

    public function thumbnailFor(string $path, MaintenanceFinding $finding): string
    {
        if (! $this->belongsToFinding($path, $finding)) {
            throw new InvalidArgumentException('La ruta principal no corresponde al hallazgo de la evidencia.');
        }

        return preg_replace('/\.[a-z0-9]{1,10}$/D', '-thumb.webp', $path) ?? throw new InvalidArgumentException('La ruta principal de la evidencia no es válida.');
    }

    public function belongsToFinding(string $path, MaintenanceFinding $finding): bool
    {
        return preg_match($this->pattern($finding, '\\.[a-z0-9]{1,10}'), $path) === 1;
    }

    public function thumbnailBelongsToFinding(string $path, MaintenanceFinding $finding): bool
    {
        return preg_match($this->pattern($finding, '-thumb\\.webp'), $path) === 1;
    }

    private function directoryFor(MaintenanceFinding $finding): string
    {
        return sprintf('maintenance/services/%d/findings/%d', $finding->maintenance_service_id, $finding->getKey());
    }

    private function pattern(MaintenanceFinding $finding, string $suffix): string
    {
        return sprintf(
            '#^%s/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}%s$#D',
            preg_quote($this->directoryFor($finding), '#'),
            $suffix,
        );
    }

    private function normalizeExtension(string $extension): string
    {
        $extension = strtolower(trim($extension));
        if (preg_match('/^[a-z0-9]{1,10}$/', $extension) !== 1) {
            throw new InvalidArgumentException('La extensión de la evidencia no es segura.');
        }

        return $extension;
    }
}
