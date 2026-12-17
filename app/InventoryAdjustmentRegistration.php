<?php

namespace App;

use App\Models\InventoryMovement;
use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\Material;
use App\Models\Plant;
use App\Models\PlantMaterial;
use App\Models\ServiceMaterialBalance;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

class InventoryAdjustmentRegistration
{
    public const PERMISSION = 'maintenance.inventory.adjust';

    private const MAXIMUM_QUANTITY = '99999999999.999';

    public function register(
        User $actor,
        int $serviceId,
        int $materialId,
        string $type,
        string $quantity,
        string $effectiveDate,
        string $reason,
    ): InventoryMovement {
        $validated = Validator::make([
            'material_id' => $materialId,
            'type' => $type,
            'quantity' => $quantity,
            'effective_date' => $effectiveDate,
            'reason' => $reason,
        ], [
            'material_id' => ['required', 'integer', 'min:1'],
            'type' => ['required', 'in:adjustment_in,adjustment_out'],
            'quantity' => ['required', 'numeric', 'decimal:0,3'],
            'effective_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:65535'],
        ], [
            'type.in' => 'Seleccione un tipo de ajuste válido.',
            'quantity.decimal' => 'La cantidad admite hasta tres decimales.',
            'effective_date.date_format' => 'La fecha efectiva debe tener el formato AAAA-MM-DD.',
            'reason.required' => 'El motivo del ajuste es obligatorio.',
        ])->validate();

        $reason = trim($validated['reason']);

        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => 'El motivo del ajuste es obligatorio y no puede contener sólo espacios.',
            ]);
        }

        $amount = BigDecimal::of((string) $validated['quantity']);
        $maximum = BigDecimal::of(self::MAXIMUM_QUANTITY);

        if ($amount->compareTo(0) <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'La cantidad del ajuste debe ser mayor que cero.',
            ]);
        }

        if ($amount->compareTo($maximum) > 0) {
            throw ValidationException::withMessages([
                'quantity' => 'La cantidad excede la capacidad permitida de DECIMAL(14,3).',
            ]);
        }

        $amount = $amount->toScale(3);
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $validated['effective_date'], config('app.timezone'));
        $movementType = InventoryMovementType::from($validated['type']);

        try {
            return DB::transaction(function () use ($actor, $serviceId, $materialId, $movementType, $amount, $date, $reason, $maximum): InventoryMovement {
                $service = MaintenanceService::query()->lockForUpdate()->findOrFail($serviceId);
                $plant = Plant::query()->lockForUpdate()->findOrFail($service->plant_id);
                $client = $plant->client()->lockForUpdate()->firstOrFail();
                $authenticatedActor = User::query()->lockForUpdate()->findOrFail($actor->getKey());
                $authenticatedActor->unsetRelation('roles')->unsetRelation('permissions');

                if (! $authenticatedActor->hasRole(['Administrador', 'Jefe de supervisores'], 'web')) {
                    throw new AuthorizationException;
                }

                Gate::forUser($authenticatedActor)->authorize('operate', [$service, self::PERMISSION]);

                if (! $plant->active || ! $client->active) {
                    throw ValidationException::withMessages([
                        'service' => 'El Servicio, la Planta y el Cliente deben estar activos para registrar ajustes.',
                    ]);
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
                        'effective_date' => 'La fecha efectiva debe estar dentro de la vigencia del Servicio.',
                    ]);
                }

                $periods = $service->periods()
                    ->whereDate('start_date', '<=', $date->toDateString())
                    ->whereDate('end_date', '>=', $date->toDateString())
                    ->lockForUpdate()
                    ->get();

                if ($periods->count() !== 1 || $periods->first()->status !== MaintenancePeriodStatus::Open) {
                    throw ValidationException::withMessages([
                        'effective_date' => 'La fecha debe pertenecer a un Periodo abierto existente del Servicio.',
                    ]);
                }

                /** @var MaintenancePeriod $period */
                $period = $periods->first();
                app(InventoryInitialMaterializationGuard::class)->assertApplied($service);

                $balance = ServiceMaterialBalance::query()
                    ->where('maintenance_service_id', $service->getKey())
                    ->where('material_id', $material->getKey())
                    ->lockForUpdate()
                    ->first();

                if ($balance === null) {
                    throw ValidationException::withMessages([
                        'material_id' => 'El material no cuenta con saldo derivado del inventario inicial aplicado para este Servicio.',
                    ]);
                }

                $before = BigDecimal::of((string) $balance->quantity)->toScale(3);
                $after = $movementType === InventoryMovementType::AdjustmentIn
                    ? $before->plus($amount)->toScale(3)
                    : $before->minus($amount)->toScale(3);

                if ($after->compareTo(0) < 0) {
                    throw ValidationException::withMessages([
                        'quantity' => 'La cantidad del ajuste excede el saldo disponible del material en este Servicio.',
                    ]);
                }

                if ($after->compareTo($maximum) > 0) {
                    throw ValidationException::withMessages([
                        'quantity' => 'El ajuste excede la capacidad permitida del saldo DECIMAL(14,3).',
                    ]);
                }

                $movement = InventoryMovement::query()->create([
                    'service_material_balance_id' => $balance->getKey(),
                    'maintenance_period_id' => $period->getKey(),
                    'maintenance_activity_id' => null,
                    'inventory_lifting_line_id' => null,
                    'type' => $movementType,
                    'quantity' => $amount->__toString(),
                    'balance_before' => $before->__toString(),
                    'balance_after' => $after->__toString(),
                    'occurred_at' => $date->startOfDay()->toDateTimeString(),
                    'performed_by' => $authenticatedActor->getKey(),
                    'reason' => $reason,
                ]);

                $balance->quantity = $after->__toString();
                $balance->save();

                return $movement;
            }, attempts: 3);
        } catch (Throwable $exception) {
            app(InventoryConcurrencyFailure::class)->rethrowIfTransient($exception);
        }
    }
}
