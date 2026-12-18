<?php

namespace App;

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
use Throwable;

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
        ?int $activityId = null,
    ): InventoryMovement {
        $validated = Validator::make([
            'activity_id' => $activityId,
            'material_id' => $materialId,
            'quantity' => $quantity,
            'effective_date' => $effectiveDate,
            'observations' => $observations,
        ], [
            'activity_id' => ['nullable', 'integer', 'min:1'],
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

        try {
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

                $activity = null;
                if ($validated['activity_id'] !== null) {
                    $activity = $service->activities()->lockForUpdate()->find($validated['activity_id']);

                    if ($activity === null || ! in_array($activity->status, ['pending', 'in_progress'], true) || $activity->cancelled_at !== null) {
                        throw ValidationException::withMessages([
                            'activity_id' => 'Seleccione una actividad vigente del Servicio que admita recobros.',
                        ]);
                    }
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
                        'material_id' => $activity === null
                            ? 'El material debe estar activo y habilitado para la Planta del Servicio.'
                            : ($material !== null && ! $material->is_active
                                ? 'El material recuperado está inactivo globalmente y no puede registrarse.'
                                : 'El material recuperado aún no está habilitado para la Planta. No se habilitó automáticamente; solicite su habilitación por el proceso autorizado.'),
                    ]);
                }

                if ($activity !== null && $material->type !== MaterialType::Recobro) {
                    throw ValidationException::withMessages([
                        'materials_recovered' => 'El material recuperado debe estar clasificado como Recobro (R).',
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
                app(InventoryInitialMaterializationGuard::class)->assertApplied($service);

                $balance = ServiceMaterialBalance::query()
                    ->where('maintenance_service_id', $service->getKey())
                    ->where('material_id', $material->getKey())
                    ->lockForUpdate()
                    ->first();

                if ($balance === null) {
                    if ($activity === null) {
                        throw ValidationException::withMessages([
                            'material_id' => 'El material no tiene un saldo derivado del inventario inicial aplicado para este Servicio.',
                        ]);
                    }

                    $balance = $service->serviceMaterialBalances()->firstOrCreate(
                        ['material_id' => $material->getKey()],
                        ['quantity' => '0.000'],
                    );

                    $balance = ServiceMaterialBalance::query()
                        ->whereKey($balance->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();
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
                    'maintenance_activity_id' => $activity?->getKey(),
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
        } catch (Throwable $exception) {
            app(InventoryConcurrencyFailure::class)->rethrowIfTransient($exception);
        }
    }
}
