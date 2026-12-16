<?php

namespace App;

use App\Models\InventoryLifting;
use App\Models\InventoryLiftingEvent;
use App\Models\InventoryMovement;
use App\Models\MaintenanceService;
use App\Models\Material;
use App\Models\Plant;
use App\Models\PlantMaterial;
use App\Models\ServiceMaterialBalance;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class InventoryEntryRegistration
{
    public const PERMISSION = 'maintenance.inventory.move';

    private const MAXIMUM_QUANTITY = '99999999999.999';

    public function register(
        User $actor,
        int $serviceId,
        int $materialId,
        string $quantity,
        string $effectiveDate,
        ?string $observations = null,
    ): InventoryMovement {
        $validated = Validator::make([
            'material_id' => $materialId,
            'quantity' => $quantity,
            'effective_date' => $effectiveDate,
            'observations' => $observations,
        ], [
            'material_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['required', 'numeric', 'decimal:0,3'],
            'effective_date' => ['required', 'date_format:Y-m-d'],
            'observations' => ['nullable', 'string', 'max:65535'],
        ], [
            'quantity.decimal' => 'La cantidad admite hasta tres decimales.',
            'effective_date.date_format' => 'La fecha del movimiento debe tener el formato AAAA-MM-DD.',
        ])->validate();

        $amount = BigDecimal::of((string) $validated['quantity']);
        $maximum = BigDecimal::of(self::MAXIMUM_QUANTITY);

        if ($amount->compareTo(0) <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'La cantidad de entrada debe ser mayor que cero.',
            ]);
        }

        if ($amount->compareTo($maximum) > 0) {
            throw ValidationException::withMessages([
                'quantity' => 'La cantidad excede la capacidad permitida de DECIMAL(14,3).',
            ]);
        }

        $amount = $amount->toScale(3);
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $validated['effective_date'], config('app.timezone'));

        return DB::transaction(function () use ($actor, $serviceId, $materialId, $amount, $date, $validated, $maximum): InventoryMovement {
            $service = MaintenanceService::query()->lockForUpdate()->findOrFail($serviceId);
            $plant = Plant::query()->lockForUpdate()->findOrFail($service->plant_id);
            $client = $plant->client()->lockForUpdate()->firstOrFail();
            $authenticatedActor = User::query()->lockForUpdate()->findOrFail($actor->getKey());
            $authenticatedActor->unsetRelation('roles')->unsetRelation('permissions');

            Gate::forUser($authenticatedActor)->authorize('operate', [$service, self::PERMISSION]);

            if (! $plant->active || ! $client->active) {
                throw ValidationException::withMessages([
                    'service' => 'El Servicio, la Planta y el Cliente deben estar activos para registrar entradas.',
                ]);
            }

            if ($authenticatedActor->hasRole('Supervisor', 'web')
                && ! $service->supervisorAssignments()->currentFor($authenticatedActor)->lockForUpdate()->exists()) {
                abort(403);
            }

            $material = Material::query()->lockForUpdate()->find($materialId);
            $plantMaterial = PlantMaterial::query()
                ->where('plant_id', $plant->getKey())
                ->where('material_id', $materialId)
                ->where('is_enabled', true)
                ->lockForUpdate()
                ->first();

            if ($material === null || ! $material->is_active || $plantMaterial === null) {
                throw ValidationException::withMessages([
                    'material_id' => 'El material debe estar activo y habilitado para la Planta del Servicio.',
                ]);
            }

            if ($date->lt(CarbonImmutable::instance($service->start_date))
                || ($service->end_date !== null && $date->gt(CarbonImmutable::instance($service->end_date)))) {
                throw ValidationException::withMessages([
                    'effective_date' => 'La fecha debe estar dentro de la vigencia del Servicio.',
                ]);
            }

            $periods = $service->periods()
                ->whereDate('start_date', '<=', $date->toDateString())
                ->whereDate('end_date', '>=', $date->toDateString())
                ->lockForUpdate()
                ->get();

            if ($periods->count() !== 1 || $periods->first()->status !== MaintenancePeriodStatus::Open) {
                throw ValidationException::withMessages([
                    'effective_date' => 'La fecha debe pertenecer a un Periodo abierto existente del Servicio. No se crearán Periodos automáticamente.',
                ]);
            }

            $period = $periods->first();
            $this->assertInitialInventoryWasMaterialized($service);

            $balance = ServiceMaterialBalance::query()
                ->where('maintenance_service_id', $service->getKey())
                ->where('material_id', $material->getKey())
                ->lockForUpdate()
                ->first();

            if ($balance === null) {
                throw ValidationException::withMessages([
                    'material_id' => 'El material no tiene un saldo derivado del inventario inicial aplicado para este Servicio.',
                ]);
            }

            $before = BigDecimal::of((string) $balance->quantity)->toScale(3);
            $after = $before->plus($amount)->toScale(3);

            if ($after->compareTo($maximum) > 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'La entrada excede la capacidad permitida del saldo DECIMAL(14,3).',
                ]);
            }

            $movement = InventoryMovement::query()->create([
                'service_material_balance_id' => $balance->getKey(),
                'maintenance_period_id' => $period->getKey(),
                'inventory_lifting_line_id' => null,
                'type' => InventoryMovementType::Entry,
                'quantity' => $amount->__toString(),
                'balance_before' => $before->__toString(),
                'balance_after' => $after->__toString(),
                'occurred_at' => $date->startOfDay()->toDateTimeString(),
                'performed_by' => $authenticatedActor->getKey(),
                'reason' => $validated['observations'],
            ]);

            $balance->quantity = $after->__toString();
            $balance->save();

            return $movement;
        }, attempts: 3);
    }

    private function assertInitialInventoryWasMaterialized(MaintenanceService $service): void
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

        $lines = $lifting->lines()->where('revision', $lifting->revision)->orderBy('id')->lockForUpdate()->get();
        $lineIds = $lines->modelKeys();
        $balances = ServiceMaterialBalance::query()
            ->where('maintenance_service_id', $service->getKey())
            ->lockForUpdate()
            ->get()
            ->keyBy('material_id');
        $movements = InventoryMovement::query()
            ->whereIn('inventory_lifting_line_id', $lineIds)
            ->where('type', InventoryMovementType::Initial->value)
            ->with(['balance', 'period'])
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
            'inventory' => 'El inventario inicial aprobado debe estar completamente aplicado antes de registrar entradas.',
        ]);
    }
}
