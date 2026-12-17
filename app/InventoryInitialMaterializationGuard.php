<?php

namespace App;

use App\Models\InventoryLifting;
use App\Models\InventoryLiftingEvent;
use App\Models\InventoryMovement;
use App\Models\MaintenanceService;
use App\Models\ServiceMaterialBalance;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

class InventoryInitialMaterializationGuard
{
    public function assertApplied(MaintenanceService $service): void
    {
        $lifting = InventoryLifting::query()
            ->where('maintenance_service_id', $service->getKey())
            ->lockForUpdate()
            ->first();

        if ($lifting === null
            || $lifting->status !== InventoryLiftingStatus::Approved
            || ! InventoryLiftingEvent::query()
                ->where('inventory_lifting_id', $lifting->getKey())
                ->where('revision', $lifting->revision)
                ->where('event', 'approved')
                ->lockForUpdate()
                ->exists()) {
            $this->throwUnmaterializedInventory();
        }

        $lines = $lifting->lines()->where('revision', $lifting->revision)->orderBy('material_id')->orderBy('id')->lockForUpdate()->get();
        $lineIds = $lines->modelKeys();
        $balances = ServiceMaterialBalance::query()
            ->where('maintenance_service_id', $service->getKey())
            ->orderBy('material_id')
            ->lockForUpdate()
            ->get()
            ->keyBy('material_id');
        $movements = InventoryMovement::query()
            ->whereIn('inventory_lifting_line_id', $lineIds)
            ->where('type', InventoryMovementType::Initial->value)
            ->with(['balance', 'period'])
            ->orderBy('inventory_lifting_line_id')
            ->lockForUpdate()
            ->get()
            ->keyBy('inventory_lifting_line_id');
        $firstPeriod = $service->periods()->orderBy('start_date')->orderBy('id')->first();

        $serviceInitialMovementCount = InventoryMovement::query()
            ->where('type', InventoryMovementType::Initial->value)
            ->whereHas('balance', fn ($query) => $query->where('maintenance_service_id', $service->getKey()))
            ->count();

        if ($lines->isEmpty()
            || $balances->count() !== $lines->count()
            || $movements->count() !== $lines->count()
            || $serviceInitialMovementCount !== $lines->count()
            || $firstPeriod === null) {
            $this->throwUnmaterializedInventory();
        }

        foreach ($lines as $line) {
            $movement = $movements->get($line->getKey());
            $balance = $movement?->balance;
            $movementPeriod = $movement?->period;
            $expected = BigDecimal::of((string) $line->quantity)->toScale(3);

            if ($movement === null
                || $balance === null
                || $movementPeriod === null
                || $movement->type !== InventoryMovementType::Initial
                || (int) $balance->maintenance_service_id !== (int) $service->getKey()
                || (int) $balance->material_id !== (int) $line->material_id
                || ! $balances->has($line->material_id)
                || (int) $balances->get($line->material_id)->getKey() !== (int) $balance->getKey()
                || BigDecimal::of((string) $movement->quantity)->compareTo($expected) !== 0
                || BigDecimal::of((string) $movement->balance_before)->compareTo('0.000') !== 0
                || BigDecimal::of((string) $movement->balance_after)->compareTo($expected) !== 0
                || (int) $movementPeriod->maintenance_service_id !== (int) $service->getKey()
                || (int) $movementPeriod->getKey() !== (int) $firstPeriod->getKey()) {
                $this->throwUnmaterializedInventory();
            }
        }
    }

    private function throwUnmaterializedInventory(): never
    {
        throw ValidationException::withMessages([
            'inventory' => 'El inventario inicial aprobado debe estar completamente aplicado antes de registrar movimientos.',
        ]);
    }
}
