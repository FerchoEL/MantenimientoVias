<?php

namespace App;

use App\Models\InventoryLifting;
use App\Models\InventoryLiftingLine;
use App\Models\InventoryMovement;
use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\ServiceMaterialBalance;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

class InventoryInitialMaterialization
{
    public const PERMISSION = 'maintenance.inventory.lifting.materialize';

    private const MAXIMUM_QUANTITY = '99999999999.999';

    /** @return array{state: string, message: string, period: ?MaintenancePeriod, lines: array<int, array{line: InventoryLiftingLine, movement: ?InventoryMovement}>} */
    public function status(User $actor, int $serviceId): array
    {
        $review = app(InventoryLiftingReview::class)->show($actor, $serviceId);
        $service = $review['service'];
        $lifting = $review['lifting'];

        if ($lifting === null || $lifting->status !== InventoryLiftingStatus::Approved) {
            return $this->state('unavailable', 'El levantamiento vigente todavía no está aprobado.', null);
        }

        if (! $lifting->events()->where('revision', $lifting->revision)->where('event', 'approved')->exists()) {
            return $this->state('blocked', 'La aprobación vigente no cuenta con su evento auditable.', null);
        }

        $lines = $this->currentApprovedLines($lifting);
        $period = $this->firstPeriod($service);
        $existing = $this->existingAccounting($service, $lines);

        if ($existing['state'] === 'applied') {
            return $this->state('applied', 'El inventario inicial ya fue aplicado.', $existing['period'], $existing['lines']);
        }

        if ($existing['state'] === 'conflict') {
            return $this->state('blocked', 'Hay movimientos o saldos previos incompatibles; no se modificó el inventario.', $period);
        }

        if ($period === null) {
            return $this->state('blocked', 'El Servicio no tiene un Periodo abierto. No se creó ningún Periodo.', null);
        }

        if (! $this->isEligiblePeriod($service, $period)) {
            return $this->state('blocked', 'El primer Periodo del Servicio debe estar abierto y comenzar con el Servicio.', $period);
        }

        if (! $this->liftingDateBelongsToPeriod($lifting, $period)) {
            return $this->state('blocked', 'La fecha del levantamiento debe pertenecer al primer Periodo del Servicio.', $period);
        }

        return $this->state('pending', 'El levantamiento aprobado está listo para materializarse en el primer Periodo abierto.', $period, $this->lineRows($lines));
    }

    /** @return array{state: string, message: string, period: ?MaintenancePeriod, lines: array<int, array{line: InventoryLiftingLine, movement: ?InventoryMovement}>} */
    public function materialize(User $actor, int $serviceId): array
    {
        try {
            return DB::transaction(function () use ($actor, $serviceId): array {
                $service = MaintenanceService::query()->lockForUpdate()->findOrFail($serviceId);
                $authenticatedActor = User::query()->lockForUpdate()->findOrFail($actor->getKey());
                $authenticatedActor->unsetRelation('roles')->unsetRelation('permissions');
                $this->authorizeMaterializer($authenticatedActor, $service);

                $lifting = InventoryLifting::query()
                    ->where('maintenance_service_id', $service->getKey())
                    ->lockForUpdate()
                    ->first();

                if ($lifting === null || $lifting->status !== InventoryLiftingStatus::Approved) {
                    throw ValidationException::withMessages([
                        'inventory_materialization' => 'Sólo se puede materializar el levantamiento aprobado vigente.',
                    ]);
                }

                if (! $lifting->events()->where('revision', $lifting->revision)->where('event', 'approved')->lockForUpdate()->exists()) {
                    throw ValidationException::withMessages([
                        'inventory_materialization' => 'La aprobación vigente no cuenta con su evento auditable.',
                    ]);
                }

                $lines = $this->currentApprovedLines($lifting, lock: true);
                $existing = $this->existingAccounting($service, $lines, lock: true);

                if ($existing['state'] === 'applied') {
                    return $this->state('applied', 'El inventario inicial ya fue aplicado; no se realizaron cambios.', $existing['period'], $existing['lines']);
                }

                if ($existing['state'] === 'conflict') {
                    throw ValidationException::withMessages([
                        'inventory_materialization' => 'Hay movimientos o saldos previos incompatibles; no se modificó el inventario.',
                    ]);
                }

                $period = $this->firstPeriod($service, lock: true);

                if ($period === null) {
                    throw ValidationException::withMessages([
                        'inventory_materialization' => 'El Servicio no tiene un Periodo abierto. No se creó ningún Periodo ni se realizaron cambios.',
                    ]);
                }

                if (! $this->isEligiblePeriod($service, $period)) {
                    throw ValidationException::withMessages([
                        'inventory_materialization' => 'El primer Periodo del Servicio debe estar abierto y comenzar con el Servicio.',
                    ]);
                }

                if (! $this->liftingDateBelongsToPeriod($lifting, $period)) {
                    throw ValidationException::withMessages([
                        'inventory_materialization' => 'La fecha del levantamiento debe pertenecer al primer Periodo del Servicio.',
                    ]);
                }

                $createdLines = [];

                foreach ($lines as $line) {
                    $quantity = BigDecimal::of((string) $line->quantity)->toScale(3)->__toString();
                    $balance = ServiceMaterialBalance::query()->create([
                        'maintenance_service_id' => $service->getKey(),
                        'material_id' => $line->material_id,
                        'quantity' => '0.000',
                    ]);

                    $movement = InventoryMovement::query()->create([
                        'service_material_balance_id' => $balance->getKey(),
                        'maintenance_period_id' => $period->getKey(),
                        'inventory_lifting_line_id' => $line->getKey(),
                        'type' => InventoryMovementType::Initial,
                        'quantity' => $quantity,
                        'balance_before' => '0.000',
                        'balance_after' => $quantity,
                        'occurred_at' => $lifting->counted_at->format('Y-m-d').' 00:00:00',
                        'performed_by' => $authenticatedActor->getKey(),
                        'reason' => "Materialización del levantamiento inicial aprobado, revisión {$lifting->revision}.",
                    ]);

                    $balance->forceFill(['quantity' => $quantity])->save();
                    $createdLines[] = ['line' => $line, 'movement' => $movement];
                }

                return $this->state('applied', 'El inventario inicial aprobado se aplicó correctamente.', $period, $createdLines);
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            $state = $this->status($actor, $serviceId);

            if ($state['state'] === 'applied') {
                return $this->state('applied', 'El inventario inicial ya fue aplicado por otra solicitud.', $state['period'], $state['lines']);
            }

            throw ValidationException::withMessages([
                'inventory_materialization' => 'La solicitud coincidió con otro cambio de inventario. Recarga la revisión antes de continuar.',
            ]);
        } catch (Throwable $exception) {
            app(InventoryConcurrencyFailure::class)->rethrowIfTransient($exception, 'inventory_materialization');
        }
    }

    /** @return Collection<int, InventoryLiftingLine> */
    private function currentApprovedLines(InventoryLifting $lifting, bool $lock = false): Collection
    {
        $query = $lifting->lines()->where('revision', $lifting->revision);

        if ($lock) {
            $query->orderBy('material_id')->orderBy('id')->lockForUpdate();
        } else {
            $query->orderBy('id');
        }

        $lines = $query->get();

        if ($lines->isEmpty()) {
            throw ValidationException::withMessages([
                'inventory_materialization' => 'La revisión aprobada no contiene líneas que puedan aplicarse.',
            ]);
        }

        $seenMaterialIds = [];
        $maximum = BigDecimal::of(self::MAXIMUM_QUANTITY);

        foreach ($lines as $line) {
            $quantity = BigDecimal::of((string) $line->quantity);
            $hasSnapshot = filled($line->material_code_snapshot)
                && filled($line->material_name_snapshot)
                && filled($line->material_type_snapshot)
                && filled($line->material_group_name_snapshot)
                && filled($line->unit_name_snapshot)
                && filled($line->unit_symbol_snapshot);

            if (isset($seenMaterialIds[$line->material_id])
                || $quantity->compareTo(0) < 0
                || $quantity->compareTo($maximum) > 0
                || ! $hasSnapshot
                || ! $line->material()->exists()) {
                throw ValidationException::withMessages([
                    'inventory_materialization' => 'La revisión aprobada contiene líneas o snapshots inconsistentes.',
                ]);
            }

            $seenMaterialIds[$line->material_id] = true;
        }

        return $lines;
    }

    /** @return array{state: string, period: ?MaintenancePeriod, lines: array<int, array{line: InventoryLiftingLine, movement: ?InventoryMovement}>} */
    private function existingAccounting(MaintenanceService $service, Collection $lines, bool $lock = false): array
    {
        $balanceQuery = ServiceMaterialBalance::query()
            ->where('maintenance_service_id', $service->getKey())
            ->orderBy('material_id')
            ->with(['material', 'movements.initialLiftingLine', 'movements.period']);

        if ($lock) {
            $balanceQuery->lockForUpdate();
        }

        $balances = $balanceQuery->get();
        $lineIds = $lines->modelKeys();
        $lineMovements = InventoryMovement::query()
            ->whereIn('inventory_lifting_line_id', $lineIds)
            ->with(['balance', 'period', 'initialLiftingLine'])
            ->when($lock, fn ($query) => $query->orderBy('inventory_lifting_line_id')->lockForUpdate())
            ->get()
            ->keyBy('inventory_lifting_line_id');
        $allMovements = $balances->flatMap(fn (ServiceMaterialBalance $balance) => $balance->movements);

        if ($balances->isEmpty() && $allMovements->isEmpty() && $lineMovements->isEmpty()) {
            return ['state' => 'empty', 'period' => null, 'lines' => $this->lineRows($lines)];
        }

        if ($balances->count() < $lines->count()
            || $allMovements->count() < $lines->count()
            || $lineMovements->count() !== $lines->count()
            || $allMovements->where('type', InventoryMovementType::Initial)->count() !== $lines->count()) {
            return ['state' => 'conflict', 'period' => null, 'lines' => []];
        }

        $expectedMaterials = $lines->keyBy('material_id');
        $firstPeriod = $this->firstPeriod($service);
        $resolvedLines = [];
        $periodId = null;

        foreach ($lines as $line) {
            $movement = $lineMovements->get($line->getKey());
            $balance = $movement?->balance;
            $movementPeriod = $movement?->period;
            $expectedQuantity = BigDecimal::of((string) $line->quantity)->toScale(3);

            if ($movement === null
                || $balance === null
                || $movementPeriod === null
                || $movement->type !== InventoryMovementType::Initial
                || (int) $balance->maintenance_service_id !== (int) $service->getKey()
                || (int) $balance->material_id !== (int) $line->material_id
                || BigDecimal::of((string) $movement->quantity)->compareTo($expectedQuantity) !== 0
                || BigDecimal::of((string) $movement->balance_before)->compareTo('0.000') !== 0
                || BigDecimal::of((string) $movement->balance_after)->compareTo($expectedQuantity) !== 0
                || (int) $movementPeriod->maintenance_service_id !== (int) $service->getKey()
                || $firstPeriod === null
                || (int) $movementPeriod->getKey() !== (int) $firstPeriod->getKey()
                || ($periodId !== null && $periodId !== (int) $movementPeriod->getKey())) {
                return ['state' => 'conflict', 'period' => null, 'lines' => []];
            }

            $periodId = (int) $movementPeriod->getKey();
            $resolvedLines[] = ['line' => $line, 'movement' => $movement];
        }

        foreach ($balances as $balance) {
            $balanceMovements = $balance->movements->sortBy('id')->values();
            $expectedLine = $expectedMaterials->get($balance->material_id);

            if ($balanceMovements->isEmpty()
                || ($expectedLine !== null && ((int) $balanceMovements->first()->getKey() !== (int) $lineMovements->get($expectedLine->getKey())->getKey()
                    || (int) $balanceMovements->first()->inventory_lifting_line_id !== (int) $expectedLine->getKey()))
                || ($expectedLine === null && ($balanceMovements->first()->type !== InventoryMovementType::Entry
                    || BigDecimal::of((string) $balanceMovements->first()->balance_before)->compareTo('0.000') !== 0))) {
                return ['state' => 'conflict', 'period' => null, 'lines' => []];
            }

            $previousBalance = BigDecimal::of((string) $balanceMovements->first()->balance_after);

            foreach ($balanceMovements->skip(1) as $movement) {
                if (! in_array($movement->type, [InventoryMovementType::Entry, InventoryMovementType::Exit, InventoryMovementType::AdjustmentIn, InventoryMovementType::AdjustmentOut], true)
                    || $movement->inventory_lifting_line_id !== null
                    || BigDecimal::of((string) $movement->balance_before)->compareTo($previousBalance) !== 0
                    || (int) $movement->period->maintenance_service_id !== (int) $service->getKey()) {
                    return ['state' => 'conflict', 'period' => null, 'lines' => []];
                }

                $previousBalance = BigDecimal::of((string) $movement->balance_after);
            }

            if (BigDecimal::of((string) $balance->quantity)->compareTo($previousBalance) !== 0) {
                return ['state' => 'conflict', 'period' => null, 'lines' => []];
            }
        }

        return [
            'state' => 'applied',
            'period' => $resolvedLines[0]['movement']->period,
            'lines' => $resolvedLines,
        ];
    }

    private function firstPeriod(MaintenanceService $service, bool $lock = false): ?MaintenancePeriod
    {
        $query = $service->periods()->orderBy('start_date')->orderBy('id');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    private function isEligiblePeriod(MaintenanceService $service, MaintenancePeriod $period): bool
    {
        $periodStart = $period->start_date->toDateString();

        return $period->status === MaintenancePeriodStatus::Open
            && $periodStart === $service->start_date->toDateString();
    }

    private function liftingDateBelongsToPeriod(InventoryLifting $lifting, MaintenancePeriod $period): bool
    {
        $date = $lifting->counted_at->toDateString();

        return $date >= $period->start_date->toDateString() && $date <= $period->end_date->toDateString();
    }

    private function authorizeMaterializer(User $actor, MaintenanceService $service): void
    {
        if (! $actor->hasRole(['Administrador', 'Jefe de supervisores'], 'web')) {
            abort(403);
        }

        Gate::forUser($actor)->authorize(self::PERMISSION);
        Gate::forUser($actor)->authorize('view', $service);
    }

    /** @param array<int, array{line: InventoryLiftingLine, movement: ?InventoryMovement}> $lines
     * @return array{state: string, message: string, period: ?MaintenancePeriod, lines: array<int, array{line: InventoryLiftingLine, movement: ?InventoryMovement}>}
     */
    private function state(string $state, string $message, ?MaintenancePeriod $period, array $lines = []): array
    {
        return compact('state', 'message', 'period', 'lines');
    }

    /** @return array<int, array{line: InventoryLiftingLine, movement: ?InventoryMovement}> */
    private function lineRows(Collection $lines): array
    {
        return $lines->map(fn (InventoryLiftingLine $line): array => ['line' => $line, 'movement' => null])->all();
    }
}
