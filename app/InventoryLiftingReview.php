<?php

namespace App;

use App\Models\Client;
use App\Models\InventoryLifting;
use App\Models\InventoryLiftingEvent;
use App\Models\InventoryLiftingLine;
use App\Models\MaintenanceService;
use App\Models\Material;
use App\Models\Plant;
use App\Models\PlantMaterial;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class InventoryLiftingReview
{
    public const REVIEW_PERMISSION = 'maintenance.inventory.lifting.review';

    public const REQUEST_CHANGES_PERMISSION = 'maintenance.inventory.lifting.request-changes';

    public const APPROVE_PERMISSION = 'maintenance.inventory.lifting.approve';

    private const CAPTURE_PERMISSION = InventoryLiftingCapture::CAPTURE_PERMISSION;

    private const MAXIMUM_QUANTITY = '99999999999.999';

    /** @return array{service: MaintenanceService, lifting: ?InventoryLifting} */
    public function show(User $actor, int $serviceId): array
    {
        $service = MaintenanceService::query()
            ->with('plant.client')
            ->findOrFail($serviceId);
        $authenticatedActor = $this->authenticatedActor($actor);

        $this->authorizeReviewer($authenticatedActor, $service, self::REVIEW_PERMISSION);

        return [
            'service' => $service,
            'lifting' => InventoryLifting::query()
                ->where('maintenance_service_id', $service->getKey())
                ->with([
                    'creator',
                    'lines.material.materialGroup',
                    'lines.material.unit',
                    'lines.material.plantMaterials' => fn ($query) => $query->where('plant_id', $service->plant_id),
                    'events.actor',
                ])
                ->first(),
        ];
    }

    public function requestChanges(User $actor, int $liftingId, int $revision, string $reason): InventoryLifting
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => 'Escribe un motivo para solicitar correcciones.',
            ]);
        }

        try {
            return DB::transaction(function () use ($actor, $liftingId, $revision, $reason): InventoryLifting {
                [$service, $authenticatedActor] = $this->lockedReviewContext($actor, $liftingId, self::REQUEST_CHANGES_PERMISSION);
                $lifting = $this->lockedLifting($service, $liftingId);
                $this->assertSubmittedRevision($lifting, $revision);

                InventoryLiftingEvent::query()->create([
                    'inventory_lifting_id' => $lifting->getKey(),
                    'revision' => $revision,
                    'event' => 'changes_requested',
                    'actor_id' => $authenticatedActor->getKey(),
                    'comment' => $reason,
                ]);

                $lifting->forceFill(['status' => InventoryLiftingStatus::ChangesRequested])->save();

                return $this->loadLifting($lifting->getKey());
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'inventory_lifting' => 'Esta revisión ya recibió una decisión. Recarga la información antes de continuar.',
            ]);
        }
    }

    public function openCorrections(
        User $actor,
        int $serviceId,
        int $liftingId,
        int $revision,
        int $draftVersion,
    ): InventoryLifting {
        try {
            return DB::transaction(function () use ($actor, $serviceId, $liftingId, $revision, $draftVersion): InventoryLifting {
                [$service, $authenticatedActor] = $this->lockedCaptureContext($actor, $serviceId);
                $lifting = $this->lockedLifting($service, $liftingId);

                if ($lifting->status !== InventoryLiftingStatus::ChangesRequested
                    || $lifting->revision !== $revision
                    || $lifting->draft_version !== $draftVersion) {
                    throw ValidationException::withMessages([
                        'revision' => 'La devolución cambió en otra sesión. Recarga la información antes de continuar.',
                    ]);
                }

                $previousRevision = $lifting->revision;
                $previousLines = $lifting->lines()
                    ->where('revision', $previousRevision)
                    ->lockForUpdate()
                    ->get();

                if ($previousLines->isEmpty()
                    || ! $lifting->events()->where('revision', $previousRevision)->where('event', 'changes_requested')->lockForUpdate()->exists()) {
                    throw ValidationException::withMessages([
                        'inventory_lifting' => 'No existe una revisión devuelta completa que pueda corregirse.',
                    ]);
                }

                $newRevision = $previousRevision + 1;
                $lifting->forceFill([
                    'revision' => $newRevision,
                    'draft_version' => $lifting->draft_version + 1,
                    'status' => InventoryLiftingStatus::Draft,
                ])->save();

                foreach ($previousLines as $previousLine) {
                    $newLine = new InventoryLiftingLine([
                        'revision' => $newRevision,
                        'material_id' => $previousLine->material_id,
                        'quantity' => $previousLine->quantity,
                        'observations' => $previousLine->observations,
                    ]);
                    $newLine->forceFill([
                        'inventory_lifting_id' => $lifting->getKey(),
                        'material_code_snapshot' => $previousLine->material_code_snapshot,
                        'material_name_snapshot' => $previousLine->material_name_snapshot,
                        'material_type_snapshot' => $previousLine->material_type_snapshot,
                        'material_group_name_snapshot' => $previousLine->material_group_name_snapshot,
                        'unit_name_snapshot' => $previousLine->unit_name_snapshot,
                        'unit_symbol_snapshot' => $previousLine->unit_symbol_snapshot,
                    ])->save();
                }

                InventoryLiftingEvent::query()->create([
                    'inventory_lifting_id' => $lifting->getKey(),
                    'revision' => $newRevision,
                    'event' => 'revision_opened',
                    'actor_id' => $authenticatedActor->getKey(),
                    'comment' => "Nueva revisión abierta a partir de la revisión {$previousRevision}.",
                ]);

                return $this->loadLifting($lifting->getKey());
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'revision' => 'La siguiente revisión ya fue abierta. Recarga la información antes de continuar.',
            ]);
        }
    }

    public function approve(User $actor, int $liftingId, int $revision): InventoryLifting
    {
        try {
            return DB::transaction(function () use ($actor, $liftingId, $revision): InventoryLifting {
                [$service, $authenticatedActor] = $this->lockedReviewContext($actor, $liftingId, self::APPROVE_PERMISSION);
                $lifting = $this->lockedLifting($service, $liftingId);
                $this->assertSubmittedRevision($lifting, $revision);
                $lines = $this->assertValidSnapshotLines($lifting, $revision);

                $plant = Plant::query()->whereKey($service->plant_id)->lockForUpdate()->firstOrFail();
                $this->enablePlantMaterialsForLines($plant, $lines);

                if ($lifting->events()->where('event', 'approved')->lockForUpdate()->exists()) {
                    throw ValidationException::withMessages([
                        'inventory_lifting' => 'Este levantamiento ya cuenta con una aprobación.',
                    ]);
                }

                InventoryLiftingEvent::query()->create([
                    'inventory_lifting_id' => $lifting->getKey(),
                    'revision' => $revision,
                    'event' => 'approved',
                    'actor_id' => $authenticatedActor->getKey(),
                ]);

                $lifting->forceFill(['status' => InventoryLiftingStatus::Approved])->save();

                return $this->loadLifting($lifting->getKey());
            });
        } catch (UniqueConstraintViolationException) {
            $approvedRevisionExists = InventoryLifting::query()
                ->whereKey($liftingId)
                ->where('status', InventoryLiftingStatus::Approved->value)
                ->whereHas('events', fn ($query) => $query->where('revision', $revision)->where('event', 'approved'))
                ->exists();

            throw ValidationException::withMessages([
                'inventory_lifting' => $approvedRevisionExists
                    ? 'Esta revisión ya fue aprobada. Recarga la información antes de continuar.'
                    : 'La habilitación de materiales tuvo un conflicto concurrente. No se aprobó parcialmente; recarga e intenta de nuevo.',
            ]);
        }
    }

    public function synchronizeApprovedPlantMaterials(int $liftingId): int
    {
        try {
            return DB::transaction(function () use ($liftingId): int {
                $serviceId = InventoryLifting::query()->whereKey($liftingId)->value('maintenance_service_id');

                if ($serviceId === null) {
                    throw ValidationException::withMessages([
                        'inventory_lifting' => 'No existe el levantamiento indicado.',
                    ]);
                }

                $service = MaintenanceService::query()->lockForUpdate()->findOrFail($serviceId);
                $plant = Plant::query()->whereKey($service->plant_id)->lockForUpdate()->firstOrFail();
                $lifting = $this->lockedLifting($service, $liftingId);
                $hasApprovedEvent = $lifting->events()
                    ->where('revision', $lifting->revision)
                    ->where('event', 'approved')
                    ->lockForUpdate()
                    ->exists();

                if ($lifting->status !== InventoryLiftingStatus::Approved || ! $hasApprovedEvent) {
                    throw ValidationException::withMessages([
                        'inventory_lifting' => 'Sólo se pueden sincronizar materiales de un levantamiento aprobado con evento de aprobación en su revisión vigente.',
                    ]);
                }

                $lines = $this->assertValidSnapshotLines($lifting, $lifting->revision);

                return $this->enablePlantMaterialsForLines($plant, $lines);
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'plant_materials' => 'La habilitación cambió en otra operación. No se aplicaron cambios parciales; vuelve a ejecutar la sincronización.',
            ]);
        }
    }

    private function authenticatedActor(User $actor): User
    {
        $authenticatedActor = User::query()->findOrFail($actor->getKey());
        $authenticatedActor->unsetRelation('roles')->unsetRelation('permissions');

        return $authenticatedActor;
    }

    /** @return array{MaintenanceService, User} */
    private function lockedReviewContext(User $actor, int $liftingId, string $permission): array
    {
        $serviceId = InventoryLifting::query()->whereKey($liftingId)->value('maintenance_service_id');

        abort_if($serviceId === null, 404);

        $service = MaintenanceService::query()->lockForUpdate()->findOrFail($serviceId);
        $authenticatedActor = User::query()->lockForUpdate()->findOrFail($actor->getKey());
        $authenticatedActor->unsetRelation('roles')->unsetRelation('permissions');

        $lifting = $this->lockedLifting($service, $liftingId);
        $this->authorizeReviewer($authenticatedActor, $service, $permission, $lifting);

        return [$service, $authenticatedActor];
    }

    private function authorizeReviewer(
        User $actor,
        MaintenanceService $service,
        string $permission,
        ?InventoryLifting $lifting = null,
    ): void {
        if (! $actor->hasRole(['Administrador', 'Jefe de supervisores'], 'web')) {
            abort(403);
        }

        Gate::forUser($actor)->authorize($permission);
        Gate::forUser($actor)->authorize('view', $service);

        if ($lifting !== null && (int) $lifting->created_by === (int) $actor->getKey()) {
            abort(403);
        }
    }

    /** @return array{MaintenanceService, User} */
    private function lockedCaptureContext(User $actor, int $serviceId): array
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

        if (! $plant->active || ! $client->active) {
            throw ValidationException::withMessages([
                'service' => 'El Servicio, la Planta y el Cliente deben estar activos para corregir el levantamiento.',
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

    private function assertSubmittedRevision(InventoryLifting $lifting, int $revision): void
    {
        if ($lifting->status !== InventoryLiftingStatus::Submitted || $lifting->revision !== $revision) {
            throw ValidationException::withMessages([
                'revision' => 'Sólo puede decidirse la revisión enviada y vigente.',
            ]);
        }

        $hasSubmittedEvent = $lifting->events()
            ->where('revision', $revision)
            ->where('event', 'submitted')
            ->lockForUpdate()
            ->exists();

        $hasLines = $lifting->lines()->where('revision', $revision)->lockForUpdate()->exists();

        if (! $hasSubmittedEvent || ! $hasLines) {
            throw ValidationException::withMessages([
                'inventory_lifting' => 'La revisión no tiene un envío auditable y líneas vigentes.',
            ]);
        }
    }

    /** @return Collection<int, InventoryLiftingLine> */
    private function assertValidSnapshotLines(InventoryLifting $lifting, int $revision): Collection
    {
        /** @var Collection<int, InventoryLiftingLine> $lines */
        $lines = $lifting->lines()->where('revision', $revision)->lockForUpdate()->get();
        $maximum = BigDecimal::of(self::MAXIMUM_QUANTITY);
        $seenMaterials = [];
        $existingMaterialIds = Material::query()
            ->whereKey($lines->pluck('material_id')->unique()->all())
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        foreach ($lines as $line) {
            $materialId = (int) $line->material_id;
            $quantity = BigDecimal::of((string) $line->quantity);
            $snapshotIsComplete = filled($line->material_code_snapshot)
                && filled($line->material_name_snapshot)
                && MaterialType::tryFrom((string) $line->material_type_snapshot) !== null
                && filled($line->material_group_name_snapshot)
                && filled($line->unit_name_snapshot)
                && filled($line->unit_symbol_snapshot);

            if (isset($seenMaterials[$materialId])
                || $materialId < 1
                || ! in_array($materialId, $existingMaterialIds, true)
                || $quantity->compareTo(0) < 0
                || $quantity->compareTo($maximum) > 0
                || ! $snapshotIsComplete) {
                throw ValidationException::withMessages([
                    'inventory_lifting' => 'La revisión contiene cantidades, materiales o snapshots inconsistentes.',
                ]);
            }

            $seenMaterials[$materialId] = true;
        }

        if ($lines->isEmpty()) {
            throw ValidationException::withMessages([
                'inventory_lifting' => 'No se puede aprobar una revisión sin materiales.',
            ]);
        }

        return $lines;
    }

    /** @param Collection<int, InventoryLiftingLine> $lines */
    private function enablePlantMaterialsForLines(Plant $plant, Collection $lines): int
    {
        $materialIds = $lines->pluck('material_id')->map(fn ($id): int => (int) $id)->all();
        $materials = Material::query()
            ->whereKey($materialIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($lines as $line) {
            $material = $materials->get((int) $line->material_id);

            if ($material === null || ! $material->is_active) {
                $code = $material?->code ?? $line->material_code_snapshot;

                throw ValidationException::withMessages([
                    'inventory_lifting' => "No se puede aprobar ni sincronizar: el material {$code} está inactivo globalmente. Active el material o corrija la revisión antes de continuar.",
                ]);
            }
        }

        $plantMaterials = PlantMaterial::query()
            ->where('plant_id', $plant->getKey())
            ->whereIn('material_id', $materialIds)
            ->orderBy('material_id')
            ->lockForUpdate()
            ->get()
            ->keyBy('material_id');
        $changes = 0;

        foreach ($lines as $line) {
            $plantMaterial = $plantMaterials->get((int) $line->material_id);

            if ($plantMaterial === null) {
                PlantMaterial::query()->create([
                    'plant_id' => $plant->getKey(),
                    'material_id' => $line->material_id,
                    'is_enabled' => true,
                ]);
                $changes++;

                continue;
            }

            if (! $plantMaterial->is_enabled) {
                $plantMaterial->update(['is_enabled' => true]);
                $changes++;
            }
        }

        return $changes;
    }

    private function loadLifting(int $liftingId): InventoryLifting
    {
        return InventoryLifting::query()
            ->with(['creator', 'lines.material.materialGroup', 'lines.material.unit', 'events.actor'])
            ->findOrFail($liftingId);
    }
}
