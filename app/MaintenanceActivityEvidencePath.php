<?php

namespace App;

use App\Models\MaintenanceActivity;
use App\Models\MaintenanceActivityProgress;
use Illuminate\Support\Str;
use InvalidArgumentException;

class MaintenanceActivityEvidencePath
{
    public function forProgress(MaintenanceActivityProgress $progress, string $extension): string
    {
        return $this->directoryFor($progress).'/'.Str::uuid().'.'.$this->normalizeExtension($extension);
    }

    public function thumbnailFor(string $path, MaintenanceActivityProgress $progress): string
    {
        if (! $this->belongsToProgress($path, $progress)) {
            throw new InvalidArgumentException('La ruta principal no corresponde al avance de la evidencia.');
        }

        return preg_replace('/\.[a-z0-9]{1,10}$/D', '-thumb.webp', $path) ?? throw new InvalidArgumentException('La ruta principal de la evidencia no es válida.');
    }

    public function belongsToProgress(string $path, MaintenanceActivityProgress $progress): bool
    {
        $pattern = sprintf(
            '#^%s/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\\.[a-z0-9]{1,10}$#D',
            preg_quote($this->directoryFor($progress), '#'),
        );

        return preg_match($pattern, $path) === 1;
    }

    public function thumbnailBelongsToProgress(string $path, MaintenanceActivityProgress $progress): bool
    {
        $pattern = sprintf(
            '#^%s/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}-thumb\.webp$#D',
            preg_quote($this->directoryFor($progress), '#'),
        );

        return preg_match($pattern, $path) === 1;
    }

    private function directoryFor(MaintenanceActivityProgress $progress): string
    {
        /** @var MaintenanceActivity $activity */
        $activity = $progress->activity()->firstOrFail();

        return sprintf(
            'maintenance/services/%d/activities/%d/progress/%d',
            $activity->maintenance_service_id,
            $activity->getKey(),
            $progress->getKey(),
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
