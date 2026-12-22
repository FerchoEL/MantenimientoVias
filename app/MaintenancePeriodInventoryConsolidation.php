<?php

namespace App;

use App\Models\MaintenancePeriod;
use App\Models\MaintenancePeriodInventory;
use App\Models\MaintenancePeriodInventoryLine;
use App\Models\MaintenanceService;
use App\Models\Material;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class MaintenancePeriodInventoryConsolidation
{
    private const MAXIMUM_BALANCE = '99999999999.999';

    /** @return array<int, array{material_id: int, material_code_snapshot: string, material_name_snapshot: string, material_type_snapshot: string, unit_name_snapshot: string, unit_symbol_snapshot: string, initial_quantity: string, entries_quantity: string, exits_quantity: string, adjustment_in_quantity: string, adjustment_out_quantity: string, final_quantity: string}> */
    public function calculate(User $actor, int $periodId, ?CarbonImmutable $asOf = null): array
    {
        $period = MaintenancePeriod::query()->with('service')->findOrFail($periodId);
        Gate::forUser(User::query()->findOrFail($actor->getKey()))->authorize('view', $period->service);

        if ($period->status !== MaintenancePeriodStatus::Open) {
            throw ValidationException::withMessages(['period' => 'El cálculo provisional sólo está disponible para un Periodo abierto.']);
        }

        return $this->calculateLines($period, $asOf ?? CarbonImmutable::now(config('app.timezone')), false);
    }

    public function materialize(User $actor, int $periodId): MaintenancePeriodInventory
    {
        try {
            return DB::transaction(function () use ($actor, $periodId): MaintenancePeriodInventory {
                $periodReference = MaintenancePeriod::query()->findOrFail($periodId);
                $service = MaintenanceService::query()->lockForUpdate()->findOrFail($periodReference->maintenance_service_id);
                $authenticatedActor = User::query()->lockForUpdate()->findOrFail($actor->getKey());
                $authenticatedActor->unsetRelation('roles')->unsetRelation('permissions');
                $period = $service->periods()->lockForUpdate()->findOrFail($periodId);

                if (! $authenticatedActor->hasAnyRole(['Administrador', 'Jefe de supervisores'], 'web')) {
                    throw new AuthorizationException;
                }

                Gate::forUser($authenticatedActor)->authorize('close', [$period, $service]);

                if (! in_array($period->status, [MaintenancePeriodStatus::Approved, MaintenancePeriodStatus::Closed], true)) {
                    throw ValidationException::withMessages(['period' => 'Sólo se puede materializar el inventario de un Periodo aprobado o consultar uno ya cerrado.']);
                }

                $existing = MaintenancePeriodInventory::query()->where('maintenance_period_id', $period->getKey())->lockForUpdate()->first();
                if ($existing !== null) {
                    return $existing->load('lines');
                }
                if ($period->start_date->greaterThan(CarbonImmutable::now(config('app.timezone'))->startOfDay())) {
                    throw ValidationException::withMessages(['period' => 'No se puede materializar anticipadamente un Periodo futuro.']);
                }

                if ($service->periods()->whereDate('start_date', '<', $period->start_date)->exists()) {
                    $laterUnmaterialized = $service->periods()
                        ->whereDate('start_date', '<', $period->start_date)
                        ->whereDoesntHave('inventory')
                        ->exists();
                    if ($laterUnmaterialized) {
                        throw ValidationException::withMessages(['period' => 'No se puede materializar este corte antes de los Periodos anteriores del Servicio.']);
                    }
                }

                if ($period->status !== MaintenancePeriodStatus::Approved) {
                    throw ValidationException::withMessages(['period' => 'Un Periodo cerrado sin snapshot requiere una decisión de backfill controlado; no se reconstruirá automáticamente.']);
                }

                $materializedAt = CarbonImmutable::now(config('app.timezone'));
                $lines = $this->calculateLines($period, $materializedAt, true);
                $inventory = MaintenancePeriodInventory::query()->create([
                    'maintenance_period_id' => $period->getKey(),
                    'materialized_at' => $materializedAt,
                    'materialized_by' => $authenticatedActor->getKey(),
                ]);

                foreach ($lines as $line) {
                    $inventory->lines()->create($line);
                }

                return $inventory->load('lines');
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            $existing = MaintenancePeriodInventory::query()->where('maintenance_period_id', $periodId)->with('lines')->first();
            if ($existing !== null) {
                return $existing;
            }

            throw $exception;
        }
    }

    /** @return array<int, array{material_id: int, material_code_snapshot: string, material_name_snapshot: string, material_type_snapshot: string, unit_name_snapshot: string, unit_symbol_snapshot: string, initial_quantity: string, entries_quantity: string, exits_quantity: string, adjustment_in_quantity: string, adjustment_out_quantity: string, final_quantity: string}> */
    private function calculateLines(MaintenancePeriod $period, CarbonImmutable $asOf, bool $definitive): array
    {
        $service = $period->service()->firstOrFail();
        $periods = $service->periods()->orderBy('start_date')->orderBy('id')->get();
        $position = $periods->search(fn (MaintenancePeriod $candidate): bool => $candidate->is($period));
        if ($position === false) {
            throw ValidationException::withMessages(['period' => 'El Periodo no pertenece a la secuencia del Servicio.']);
        }

        $previous = $position > 0 ? $periods->get($position - 1) : null;
        if ($previous === null && ! $period->start_date->equalTo($service->start_date)) {
            throw ValidationException::withMessages(['period' => 'El primer Periodo del Servicio debe comenzar con el Servicio.']);
        }
        if ($previous !== null && $service->report_frequency !== ReportFrequency::None
            && ! $previous->end_date->copy()->addDay()->equalTo($period->start_date)) {
            throw ValidationException::withMessages(['period' => 'Existe un hueco o solapamiento entre Periodos; no se puede consolidar el corte.']);
        }

        $previousLines = collect();
        if ($previous !== null) {
            foreach ($periods->take($position) as $priorPeriod) {
                if (! $priorPeriod->inventory()->exists()) {
                    throw ValidationException::withMessages(['period' => 'Falta un corte definitivo anterior del mismo Servicio; no se puede continuar la cadena.']);
                }
            }
            $previousLines = $previous->inventory()->firstOrFail()->lines()->with('material')->get()->keyBy('material_id');
        } else {
            app(InventoryInitialMaterializationGuard::class)->assertApplied($service);
        }

        $movements = $period->inventoryMovements()
            ->with(['balance.material.unit', 'activity'])
            ->orderBy('occurred_at')->orderBy('id')->get();

        $asOfLines = [];
        foreach ($movements as $movement) {
            if ($movement->occurred_at->greaterThan($asOf)) {
                if ($definitive) {
                    throw ValidationException::withMessages(['period' => 'Hay movimientos fechados después del instante de materialización.']);
                }

                continue;
            }
            if ($movement->occurred_at->toDateString() < $period->start_date->toDateString()
                || $movement->occurred_at->toDateString() > $period->end_date->toDateString()
                || (int) $movement->balance->maintenance_service_id !== (int) $service->getKey()
                || ($movement->activity !== null && (int) $movement->activity->maintenance_service_id !== (int) $service->getKey())) {
                throw ValidationException::withMessages(['period' => 'Se detectó un movimiento fuera del Servicio o de las fechas del Periodo.']);
            }
            if ($movement->type === InventoryMovementType::Initial && $previous !== null) {
                throw ValidationException::withMessages(['period' => 'Un movimiento initial sólo puede abrir el primer Periodo del Servicio.']);
            }
            $asOfLines[] = $movement;
        }

        /** @var Collection<int, array<string, mixed>> $rows */
        $rows = collect();
        foreach ($previousLines as $materialId => $previousLine) {
            $rows->put((int) $materialId, [
                'material_id' => (int) $materialId,
                'metadata' => $this->metadataFromLine($previousLine),
                'initial' => BigDecimal::of((string) $previousLine->final_quantity),
                'entries' => BigDecimal::zero(),
                'exits' => BigDecimal::zero(),
                'adjustment_in' => BigDecimal::zero(),
                'adjustment_out' => BigDecimal::zero(),
                'running' => BigDecimal::of((string) $previousLine->final_quantity),
                'has_movement' => false,
            ]);
        }

        foreach ($asOfLines as $movement) {
            $material = $movement->balance->material;
            $materialId = (int) $material->getKey();
            $row = $rows->get($materialId) ?? [
                'material_id' => $materialId,
                'metadata' => $this->metadataFromMaterial($material),
                'initial' => BigDecimal::zero(),
                'entries' => BigDecimal::zero(),
                'exits' => BigDecimal::zero(),
                'adjustment_in' => BigDecimal::zero(),
                'adjustment_out' => BigDecimal::zero(),
                'running' => BigDecimal::zero(),
                'has_movement' => false,
            ];
            $quantity = BigDecimal::of((string) $movement->quantity)->toScale(3);
            $before = BigDecimal::of((string) $movement->balance_before)->toScale(3);
            $after = BigDecimal::of((string) $movement->balance_after)->toScale(3);

            if ($movement->type === InventoryMovementType::Initial) {
                if ($before->compareTo('0.000') !== 0 || $after->compareTo($quantity) !== 0 || $row['has_movement']) {
                    throw ValidationException::withMessages(['period' => 'El movimiento initial no es una apertura válida.']);
                }
                $row['initial'] = $quantity;
                $row['running'] = $quantity;
            } else {
                if ($before->compareTo($row['running']) !== 0) {
                    throw ValidationException::withMessages(['period' => 'La secuencia de saldos de los movimientos no coincide con la apertura calculada.']);
                }
                $expected = match ($movement->type) {
                    InventoryMovementType::Entry, InventoryMovementType::AdjustmentIn => $before->plus($quantity),
                    InventoryMovementType::Exit, InventoryMovementType::AdjustmentOut => $before->minus($quantity),
                    InventoryMovementType::Initial => $quantity,
                };
                if ($expected->compareTo($after) !== 0 || $after->compareTo(0) < 0) {
                    throw ValidationException::withMessages(['period' => 'Un movimiento contiene una secuencia aritmética inconsistente.']);
                }
                match ($movement->type) {
                    InventoryMovementType::Entry => $row['entries'] = $row['entries']->plus($quantity),
                    InventoryMovementType::Exit => $row['exits'] = $row['exits']->plus($quantity),
                    InventoryMovementType::AdjustmentIn => $row['adjustment_in'] = $row['adjustment_in']->plus($quantity),
                    InventoryMovementType::AdjustmentOut => $row['adjustment_out'] = $row['adjustment_out']->plus($quantity),
                    InventoryMovementType::Initial => null,
                };
                $row['running'] = $after;
            }
            $row['metadata'] = $this->metadataFromMaterial($material);
            $row['has_movement'] = true;
            $rows->put($materialId, $row);
        }

        return $rows->sortKeys()->map(function (array $row): array {
            $final = $row['initial']->plus($row['entries'])->minus($row['exits'])->plus($row['adjustment_in'])->minus($row['adjustment_out'])->toScale(3);
            if ($final->compareTo(0) < 0 || $final->compareTo(self::MAXIMUM_BALANCE) > 0) {
                throw ValidationException::withMessages(['period' => 'El saldo final es negativo o excede DECIMAL(14,3).']);
            }
            foreach (['entries', 'exits', 'adjustment_in', 'adjustment_out'] as $flow) {
                $maximumFlow = BigDecimal::of(str_repeat('9', 62).'.999');
                if ($row[$flow]->compareTo($maximumFlow) > 0) {
                    throw ValidationException::withMessages(['period' => 'Un acumulado excede la capacidad DECIMAL(65,3).']);
                }
            }

            return [
                'material_id' => $row['material_id'],
                ...$row['metadata'],
                'initial_quantity' => $row['initial']->toScale(3)->__toString(),
                'entries_quantity' => $row['entries']->toScale(3)->__toString(),
                'exits_quantity' => $row['exits']->toScale(3)->__toString(),
                'adjustment_in_quantity' => $row['adjustment_in']->toScale(3)->__toString(),
                'adjustment_out_quantity' => $row['adjustment_out']->toScale(3)->__toString(),
                'final_quantity' => $final->__toString(),
            ];
        })->all();
    }

    /** @return array{material_code_snapshot: string, material_name_snapshot: string, material_type_snapshot: string, unit_name_snapshot: string, unit_symbol_snapshot: string} */
    private function metadataFromMaterial(Material $material): array
    {
        return [
            'material_code_snapshot' => $material->code,
            'material_name_snapshot' => $material->name,
            'material_type_snapshot' => $material->type->value,
            'unit_name_snapshot' => $material->unit->name,
            'unit_symbol_snapshot' => $material->unit->symbol,
        ];
    }

    /** @return array{material_code_snapshot: string, material_name_snapshot: string, material_type_snapshot: string, unit_name_snapshot: string, unit_symbol_snapshot: string} */
    private function metadataFromLine(MaintenancePeriodInventoryLine $line): array
    {
        return [
            'material_code_snapshot' => $line->material_code_snapshot,
            'material_name_snapshot' => $line->material_name_snapshot,
            'material_type_snapshot' => $line->material_type_snapshot,
            'unit_name_snapshot' => $line->unit_name_snapshot,
            'unit_symbol_snapshot' => $line->unit_symbol_snapshot,
        ];
    }
}
