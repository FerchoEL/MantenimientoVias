<?php

namespace App;

use App\Models\Client;
use App\Models\InventoryLifting;
use App\Models\InventoryLiftingEvent;
use App\Models\InventoryLiftingLine;
use App\Models\MaintenanceService;
use App\Models\Material;
use App\Models\Plant;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class InventoryLiftingCapture
{
    public const CAPTURE_PERMISSION = 'maintenance.inventory.lifting.capture';

    private const MAXIMUM_QUANTITY = '99999999999.999';

    /** @return array{service: MaintenanceService, lifting: ?InventoryLifting} */
    public function show(User $actor, int $serviceId): array
    {
        $service = MaintenanceService::query()
            ->with('plant.client')
            ->findOrFail($serviceId);
        $authenticatedActor = $this->authenticatedActor($actor);

        $this->authorizeRead($authenticatedActor, $service);

        return [
            'service' => $service,
            'lifting' => InventoryLifting::query()
                ->where('maintenance_service_id', $service->getKey())
                ->with(['creator', 'lines.material.materialGroup', 'lines.material.unit', 'events.actor'])
                ->first(),
        ];
    }

    /** @param array<string, mixed> $data */
    public function createDraft(User $actor, int $serviceId, array $data): InventoryLifting
    {
        try {
            return DB::transaction(function () use ($actor, $serviceId, $data): InventoryLifting {
                [$service, $authenticatedActor] = $this->lockedOperationalContext($actor, $serviceId);
                $validated = $this->validatePayload($service, $data, allowEmpty: true);
                $existing = InventoryLifting::query()
                    ->where('maintenance_service_id', $service->getKey())
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    return $this->loadLifting($existing->getKey());
                }

                return InventoryLifting::query()->create([
                    'maintenance_service_id' => $service->getKey(),
                    'created_by' => $authenticatedActor->getKey(),
                    'counted_at' => $validated['counted_at'],
                    'observations' => $validated['observations'],
                ])->load(['creator', 'lines.material.materialGroup', 'lines.material.unit', 'events.actor']);
            });
        } catch (UniqueConstraintViolationException $exception) {
            $existing = InventoryLifting::query()->where('maintenance_service_id', $serviceId)->first();

            if ($existing !== null) {
                return $this->loadLifting($existing->getKey());
            }

            throw $exception;
        }
    }

    /** @param array<string, mixed> $data */
    public function saveDraft(
        User $actor,
        int $serviceId,
        int $liftingId,
        int $revision,
        int $draftVersion,
        array $data,
    ): InventoryLifting {
        return DB::transaction(function () use ($actor, $serviceId, $liftingId, $revision, $draftVersion, $data): InventoryLifting {
            [$service, $authenticatedActor] = $this->lockedOperationalContext($actor, $serviceId);
            $lifting = $this->lockedLifting($service, $liftingId);

            $this->assertEditableVersion($lifting, $revision, $draftVersion);
            $validated = $this->validatePayload($service, $data, allowEmpty: true);
            $materials = $this->activeMaterialsForLines($validated['lines']);

            $lifting->forceFill([
                'counted_at' => $validated['counted_at'],
                'observations' => $validated['observations'],
                'draft_version' => $draftVersion + 1,
            ])->save();

            $this->replaceDraftLines($lifting, $validated['lines'], $materials);

            return $this->loadLifting($lifting->getKey());
        });
    }

    /** @param array<string, mixed> $data */
    public function submit(
        User $actor,
        int $serviceId,
        int $liftingId,
        int $revision,
        int $draftVersion,
        array $data,
    ): InventoryLifting {
        return DB::transaction(function () use ($actor, $serviceId, $liftingId, $revision, $draftVersion, $data): InventoryLifting {
            [$service, $authenticatedActor] = $this->lockedOperationalContext($actor, $serviceId);
            $lifting = $this->lockedLifting($service, $liftingId);

            $this->assertEditableVersion($lifting, $revision, $draftVersion);
            $validated = $this->validatePayload($service, $data, allowEmpty: false);
            $materials = $this->activeMaterialsForLines($validated['lines']);

            $lifting->forceFill([
                'counted_at' => $validated['counted_at'],
                'observations' => $validated['observations'],
                'draft_version' => $draftVersion + 1,
            ])->save();

            $this->replaceDraftLines($lifting, $validated['lines'], $materials, includeSnapshots: true);

            InventoryLiftingEvent::query()->create([
                'inventory_lifting_id' => $lifting->getKey(),
                'revision' => $revision,
                'event' => 'submitted',
                'actor_id' => $authenticatedActor->getKey(),
            ]);

            $lifting->forceFill(['status' => InventoryLiftingStatus::Submitted])->save();

            return $this->loadLifting($lifting->getKey());
        });
    }

    private function authenticatedActor(User $actor): User
    {
        return User::query()->findOrFail($actor->getKey());
    }

    private function authorizeRead(User $actor, MaintenanceService $service): void
    {
        if (! $actor->hasRole('Supervisor', 'web')) {
            abort(403);
        }

        Gate::forUser($actor)->authorize('maintenance.inventory.view');
        Gate::forUser($actor)->authorize('view', $service);
    }

    /** @return array{MaintenanceService, User} */
    private function lockedOperationalContext(User $actor, int $serviceId): array
    {
        $service = MaintenanceService::query()->lockForUpdate()->findOrFail($serviceId);
        $plant = Plant::query()->lockForUpdate()->findOrFail($service->plant_id);
        $client = Client::query()->lockForUpdate()->findOrFail($plant->client_id);
        $authenticatedActor = User::query()->lockForUpdate()->findOrFail($actor->getKey());
        $authenticatedActor->unsetRelation('roles')->unsetRelation('permissions');

        if (! $authenticatedActor->hasRole('Supervisor', 'web')) {
            abort(403);
        }

        Gate::forUser($authenticatedActor)->authorize('operate', [$service, self::CAPTURE_PERMISSION]);

        if ($service->status !== MaintenanceServiceStatus::Active || ! $plant->active || ! $client->active) {
            throw ValidationException::withMessages([
                'service' => 'El Servicio, la Planta y el Cliente deben estar activos para capturar el levantamiento.',
            ]);
        }

        $hasCurrentAssignment = $service->supervisorAssignments()
            ->currentFor($authenticatedActor)
            ->lockForUpdate()
            ->exists();

        if (! $hasCurrentAssignment) {
            abort(403);
        }

        return [$service, $authenticatedActor];
    }

    private function lockedLifting(MaintenanceService $service, int $liftingId): InventoryLifting
    {
        return InventoryLifting::query()
            ->where('maintenance_service_id', $service->getKey())
            ->whereKey($liftingId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function assertEditableVersion(InventoryLifting $lifting, int $revision, int $draftVersion): void
    {
        if ($lifting->status !== InventoryLiftingStatus::Draft) {
            throw ValidationException::withMessages([
                'inventory_lifting' => 'El levantamiento ya fue enviado y no admite cambios.',
            ]);
        }

        if ($lifting->revision !== $revision || $lifting->draft_version !== $draftVersion) {
            throw ValidationException::withMessages([
                'revision' => 'El borrador cambió en otra sesión. Recargue la información antes de continuar.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{counted_at: string, observations: ?string, lines: array<int, array{material_id: int, quantity: string, observations: ?string}>}
     */
    private function validatePayload(MaintenanceService $service, array $data, bool $allowEmpty): array
    {
        $unexpectedKeys = array_diff(array_keys($data), ['counted_at', 'observations', 'lines']);

        if ($unexpectedKeys !== []) {
            throw ValidationException::withMessages([
                'data' => 'El formulario contiene datos no permitidos.',
            ]);
        }

        $validated = Validator::make($data, [
            'counted_at' => ['required', 'date_format:Y-m-d'],
            'observations' => ['nullable', 'string'],
            'lines' => ['present', 'array'],
            'lines.*' => ['required', 'array:material_id,quantity,observations'],
            'lines.*.material_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'numeric', 'decimal:0,3'],
            'lines.*.observations' => ['nullable', 'string'],
        ])->validate();

        if (! $allowEmpty && $validated['lines'] === []) {
            throw ValidationException::withMessages([
                'lines' => 'Agregue al menos un material antes de enviar el levantamiento.',
            ]);
        }

        $countedAt = CarbonImmutable::createFromFormat('!Y-m-d', $validated['counted_at']);

        if ($countedAt->lt($service->start_date) || ($service->end_date !== null && $countedAt->gt($service->end_date))) {
            throw ValidationException::withMessages([
                'counted_at' => 'La fecha del levantamiento debe estar dentro de la vigencia del Servicio.',
            ]);
        }

        if (count($validated['lines']) > 0x7FFFFFFF) {
            throw ValidationException::withMessages([
                'lines' => 'La cantidad de materiales excede el límite permitido.',
            ]);
        }

        $groupedLines = [];
        $maximum = BigDecimal::of(self::MAXIMUM_QUANTITY);

        foreach ($validated['lines'] as $index => $line) {
            $quantity = $line['quantity'];

            if (! is_string($quantity) && ! is_int($quantity)) {
                throw ValidationException::withMessages([
                    "lines.{$index}.quantity" => 'Capture la cantidad como decimal exacto, sin convertirla a número aproximado.',
                ]);
            }

            $decimal = BigDecimal::of((string) $quantity);
            $materialId = (int) $line['material_id'];

            if ($decimal->compareTo(0) < 0) {
                throw ValidationException::withMessages([
                    "lines.{$index}.quantity" => 'La cantidad debe estar entre 0.000 y 99999999999.999.',
                ]);
            }

            $groupedLines[$materialId] ??= [
                'quantity' => BigDecimal::zero(),
                'observations' => [],
            ];

            $total = $groupedLines[$materialId]['quantity']->plus($decimal);

            if ($total->compareTo($maximum) > 0) {
                throw ValidationException::withMessages([
                    "lines.{$index}.quantity" => 'La cantidad consolidada por material excede el máximo de 99999999999.999.',
                ]);
            }

            $groupedLines[$materialId]['quantity'] = $total;

            if (($line['observations'] ?? null) !== null && $line['observations'] !== '') {
                $groupedLines[$materialId]['observations'][] = $line['observations'];
            }
        }

        $lines = [];

        foreach ($groupedLines as $materialId => $groupedLine) {
            $lines[] = [
                'material_id' => (int) $materialId,
                'quantity' => (string) $groupedLine['quantity']->toScale(3),
                'observations' => $groupedLine['observations'] === []
                    ? null
                    : implode("\n", $groupedLine['observations']),
            ];
        }

        return [
            'counted_at' => $countedAt->toDateString(),
            'observations' => $validated['observations'] ?? null,
            'lines' => $lines,
        ];
    }

    /** @param array<int, array{material_id: int, quantity: string, observations: ?string}> $lines
     * @return Collection<int, Material>
     */
    private function activeMaterialsForLines(array $lines): Collection
    {
        $materialIds = collect($lines)->pluck('material_id')->unique()->values();

        if ($materialIds->isEmpty()) {
            return new Collection;
        }

        $materials = Material::query()
            ->with(['materialGroup', 'unit'])
            ->whereKey($materialIds)
            ->lockForUpdate()
            ->get()
            ->keyBy(fn (Material $material): int => (int) $material->getKey());

        if ($materials->count() !== $materialIds->count()) {
            throw ValidationException::withMessages([
                'lines' => 'La selección contiene materiales que ya no existen.',
            ]);
        }

        foreach ($materials as $material) {
            if (! $material->is_active) {
                throw ValidationException::withMessages([
                    'lines' => 'Sólo se pueden capturar materiales globales activos.',
                ]);
            }
        }

        return $materials;
    }

    /**
     * @param  array<int, array{material_id: int, quantity: string, observations: ?string}>  $lines
     * @param  Collection<int, Material>  $materials
     */
    private function replaceDraftLines(
        InventoryLifting $lifting,
        array $lines,
        Collection $materials,
        bool $includeSnapshots = false,
    ): void {
        $lifting->lines()
            ->where('revision', $lifting->revision)
            ->lockForUpdate()
            ->get()
            ->each
            ->delete();

        foreach ($lines as $lineData) {
            $line = new InventoryLiftingLine([
                'revision' => $lifting->revision,
                'material_id' => $lineData['material_id'],
                'quantity' => $lineData['quantity'],
                'observations' => $lineData['observations'],
            ]);

            if ($includeSnapshots) {
                $material = $materials->get($lineData['material_id']);
                $line->forceFill([
                    'material_code_snapshot' => $material->code,
                    'material_name_snapshot' => $material->name,
                    'material_type_snapshot' => $material->type->value,
                    'material_group_name_snapshot' => $material->materialGroup->name,
                    'unit_name_snapshot' => $material->unit->name,
                    'unit_symbol_snapshot' => $material->unit->symbol,
                ]);
            }

            $lifting->lines()->save($line);
        }
    }

    private function loadLifting(int $liftingId): InventoryLifting
    {
        return InventoryLifting::query()
            ->with(['creator', 'lines.material.materialGroup', 'lines.material.unit', 'events.actor'])
            ->findOrFail($liftingId);
    }
}
