<?php

namespace App;

use App\Models\ServiceMaterialBalance;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class InventoryMovementChronology
{
    public function assertAllowed(ServiceMaterialBalance $balance, CarbonImmutable $date): void
    {
        $latest = $balance->movements()->orderByDesc('occurred_at')->orderByDesc('id')->lockForUpdate()->first();

        if ($latest !== null && $date->lt($latest->occurred_at)) {
            $minimum = CarbonImmutable::instance($latest->occurred_at);
            if (! $minimum->isStartOfDay()) {
                $minimum = $minimum->addDay()->startOfDay();
            }

            throw ValidationException::withMessages([
                'effective_date' => 'La fecha mínima permitida para este material es '.$minimum->format('d/m/Y').'.',
            ]);
        }
    }
}
