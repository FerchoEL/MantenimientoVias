<?php

namespace App;

use App\Models\MaintenanceActivity;
use App\Models\MaintenanceActivityConcept;
use App\Models\MaintenanceActivityEvent;
use App\Models\MaintenanceActivityProgress;
use App\Models\MaintenanceActivitySuboption;
use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\MaintenanceUnit;
use App\Models\Track;
use App\Models\TrackSection;
use App\Models\TrackSwitch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

class MaintenanceActivityCapture
{
    /** @param array<string, mixed> $data
     * @param  array<int, UploadedFile>  $photos
     * @param  array<int, array{material_id: int|string, quantity: int|float|string, observations?: ?string}>  $materialsUsed
     */
    public function createWithPhotos(User $actor, int $serviceId, array $data, array $photos, array $materialsUsed = [], array $materialsRecovered = []): MaintenanceActivity
    {
        if ($photos === []) {
            return $this->create($actor, $serviceId, $data, $materialsUsed, $materialsRecovered);
        }

        try {
            return DB::transaction(function () use ($actor, $serviceId, $data, $photos, $materialsUsed, $materialsRecovered): MaintenanceActivity {
                $activity = $this->create($actor, $serviceId, $data, $materialsUsed, $materialsRecovered);
                $progress = $activity->progresses()->orderByDesc('id')->firstOrFail();

                app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $serviceId, $activity->id, $progress->id, $photos);

                return $activity;
            });
        } catch (Throwable $exception) {
            app(InventoryConcurrencyFailure::class)->rethrowIfTransient($exception);
        }
    }

    /** @param array<string, mixed> $data
     * @param  array<int, array{material_id: int|string, quantity: int|float|string, observations?: ?string}>  $materialsUsed
     */
    public function create(User $actor, int $serviceId, array $data, array $materialsUsed = [], array $materialsRecovered = []): MaintenanceActivity
    {
        $materialsUsed = $this->validateMaterialsUsed($materialsUsed);
        $materialsRecovered = $this->validateMaterialsRecovered($materialsRecovered);

        try {
            return DB::transaction(function () use ($actor, $serviceId, $data, $materialsUsed, $materialsRecovered): MaintenanceActivity {
                $service = MaintenanceService::query()->lockForUpdate()->findOrFail($serviceId);
                Gate::forUser(User::query()->findOrFail($actor->id))->authorize('operate', [$service, 'maintenance.activity.create']);
                $date = CarbonImmutable::parse($data['execution_date'] ?? now())->startOfDay();
                $period = app(MaintenancePeriodLifecycle::class)->findOrOpenForCapture($service, $date, $actor);
                $item = isset($data['maintenance_work_program_item_id']) ? $service->workProgramItems()->lockForUpdate()->findOrFail($data['maintenance_work_program_item_id']) : null;
                $program = $service->workProgram()->lockForUpdate()->first();
                if ($item && ($program?->status !== MaintenanceWorkProgramStatus::Active || $item->status !== 'planned')) {
                    throw ValidationException::withMessages(['maintenance_work_program_item_id' => 'Seleccione una partida vigente de un programa activo.']);
                }
                $item?->assertReadyForActivation();
                $conceptId = $item?->maintenance_activity_concept_id ?? $data['maintenance_activity_concept_id'] ?? null;
                $unitId = $item?->maintenance_unit_id ?? $data['maintenance_unit_id'] ?? null;
                $concept = MaintenanceActivityConcept::query()->with('category')->findOrFail($conceptId);
                $unit = MaintenanceUnit::query()->findOrFail($unitId);
                if (! $concept->active || ! $concept->category->active || ! $unit->active) {
                    throw ValidationException::withMessages(['maintenance_activity_concept_id' => 'Seleccione un concepto y unidad activos.']);
                }
                $suboptionId = $item?->maintenance_activity_suboption_id ?? ($data['maintenance_activity_suboption_id'] ?? null);
                $sectionId = array_key_exists('track_section_id', $data) ? $data['track_section_id'] : $item?->track_section_id;
                $trackId = array_key_exists('track_id', $data) ? $data['track_id'] : ($sectionId === null ? $item?->track_id : null);
                $switchId = array_key_exists('track_switch_id', $data) ? $data['track_switch_id'] : $item?->track_switch_id;
                $selectedTrackId = $data['selected_track_id'] ?? null;
                if ($suboptionId !== null && ! MaintenanceActivitySuboption::query()->whereKey($suboptionId)->where('maintenance_activity_concept_id', $conceptId)->where('active', true)->exists()) {
                    throw ValidationException::withMessages(['maintenance_activity_suboption_id' => 'La subopción debe pertenecer al concepto y estar activa.']);
                }
                if ($sectionId === null && $switchId === null) {
                    throw ValidationException::withMessages(['track_section_id' => 'Seleccione una vía con tramo o un cambio de vía.']);
                }
                if ($trackId !== null || ($sectionId !== null && $switchId !== null) || ($switchId !== null && $selectedTrackId !== null)) {
                    throw ValidationException::withMessages(['track_id' => 'Seleccione una sola ubicación: vía con tramo o cambio.']);
                }
                if ($sectionId !== null) {
                    $selectedTrack = Track::query()->whereKey($selectedTrackId)->where('plant_id', $service->plant_id)->where('active', true)->first();
                    $section = TrackSection::query()->with('track')->whereKey($sectionId)->where('active', true)->first();
                    if ($selectedTrack === null || $section === null || ! $section->track->active || $section->track->plant_id !== $service->plant_id || $section->track_id !== $selectedTrack->id) {
                        throw ValidationException::withMessages(['track_section_id' => 'El tramo debe pertenecer a la vía activa seleccionada de la planta del Servicio.']);
                    }
                }
                if ($switchId !== null && ! TrackSwitch::query()->whereKey($switchId)->where('plant_id', $service->plant_id)->where('active', true)->exists()) {
                    throw ValidationException::withMessages(['track_switch_id' => 'El cambio debe pertenecer a la planta del Servicio y estar activo.']);
                }
                $deviationReason = $item ? null : trim((string) ($data['deviation_reason'] ?? ''));
                if (! $item && $deviationReason === '') {
                    throw ValidationException::withMessages(['deviation_reason' => 'Indique el motivo de la actividad no programada.']);
                }
                if ($deviationReason !== null && mb_strlen($deviationReason) > 65535) {
                    throw ValidationException::withMessages(['deviation_reason' => 'El motivo de la actividad no programada no puede exceder 65535 caracteres.']);
                }
                $finalStatus = $this->statusFromCompletion($data);
                $status = $materialsUsed === [] && $materialsRecovered === [] ? $finalStatus : 'in_progress';
                $timestamp = now();
                $activity = $service->activities()->create([
                    'maintenance_work_program_item_id' => $item?->id, 'maintenance_activity_concept_id' => $conceptId,
                    'maintenance_activity_suboption_id' => $suboptionId, 'maintenance_unit_id' => $unitId,
                    'track_id' => $trackId, 'track_section_id' => $sectionId, 'track_switch_id' => $switchId,
                    'origin' => $item ? 'programmed' : 'unprogrammed', 'status' => $status, 'responsible_id' => $data['responsible_id'],
                    'program_revision' => $item ? $program->revision : null, 'planned_quantity_reference' => $item?->quantity,
                    'program_snapshot' => $item?->planningSnapshot(), 'deviation_reason' => $deviationReason, 'notes' => $data['notes'] ?? null,
                    'started_at' => $timestamp, 'completed_at' => $status === 'completed' ? $timestamp : null,
                    'created_by' => $actor->id, 'updated_by' => $actor->id,
                ]);
                $progress = MaintenanceActivityProgress::create(['maintenance_activity_id' => $activity->id, 'maintenance_period_id' => $period->id, 'execution_date' => $date, 'quantity' => $data['quantity'], 'captured_by' => $actor->id, 'notes' => $data['notes'] ?? null, 'created_by' => $actor->id, 'updated_by' => $actor->id]);
                $this->registerMaterialMovements($actor, $service->id, $activity->id, $date, $materialsUsed, $materialsRecovered);

                if ($activity->status !== $finalStatus) {
                    $activity->forceFill([
                        'status' => $finalStatus,
                        'completed_at' => $finalStatus === 'completed' ? $timestamp : null,
                        'updated_by' => $actor->id,
                    ])->save();
                }

                MaintenanceActivityEvent::create(['maintenance_activity_id' => $activity->id, 'maintenance_activity_progress_id' => $progress->id, 'operation' => 'created', 'after_values' => array_filter(['status' => $activity->status, 'origin' => $activity->origin, 'deviation_reason' => $activity->deviation_reason, 'completed_at' => $activity->completed_at?->toDateTimeString()], fn (mixed $value): bool => $value !== null), 'created_by' => $actor->id]);

                return $activity;
            }, attempts: 3);
        } catch (Throwable $exception) {
            app(InventoryConcurrencyFailure::class)->rethrowIfTransient($exception);
        }
    }

    /** @param array<string, mixed> $data
     * @param  array<int, array{material_id: int|string, quantity: int|float|string, observations?: ?string}>  $materialsUsed
     */
    public function addProgress(User $actor, int $serviceId, int $activityId, array $data, array $materialsUsed = [], array $materialsRecovered = []): MaintenanceActivityProgress
    {
        $materialsUsed = $this->validateMaterialsUsed($materialsUsed);
        $materialsRecovered = $this->validateMaterialsRecovered($materialsRecovered);

        try {
            return DB::transaction(function () use ($actor, $serviceId, $activityId, $data, $materialsUsed, $materialsRecovered): MaintenanceActivityProgress {
                $service = MaintenanceService::query()->lockForUpdate()->findOrFail($serviceId);
                $authenticatedActor = User::query()->findOrFail($actor->id);
                Gate::forUser($authenticatedActor)->authorize('operate', [$service, 'maintenance.activity.create']);
                $activity = $service->activities()->lockForUpdate()->findOrFail($activityId);
                if (! in_array($activity->status, ['pending', 'in_progress'], true)) {
                    throw ValidationException::withMessages(['activity' => 'La actividad no admite nuevos avances.']);
                }

                $date = CarbonImmutable::parse($data['execution_date'] ?? now())->startOfDay();
                if ($authenticatedActor->hasRole('Supervisor', 'web') && ! $service->supervisorAssignments()
                    ->where('user_id', $authenticatedActor->id)
                    ->where('active', true)
                    ->whereDate('start_date', '<=', $date)
                    ->where(fn (Builder $query): Builder => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $date))
                    ->exists()) {
                    throw ValidationException::withMessages(['execution_date' => 'La fecha debe estar dentro de una asignación vigente del Supervisor.']);
                }

                $period = app(MaintenancePeriodLifecycle::class)->findOrOpenForCapture($service, $date, $authenticatedActor);
                $progress = $activity->progresses()->create([
                    'maintenance_period_id' => $period->id,
                    'execution_date' => $date,
                    'quantity' => $data['quantity'],
                    'captured_by' => $authenticatedActor->id,
                    'notes' => $data['notes'] ?? null,
                    'created_by' => $authenticatedActor->id,
                    'updated_by' => $authenticatedActor->id,
                ]);
                $status = $this->statusFromCompletion($data);
                $timestamp = now();
                $this->registerMaterialMovements($authenticatedActor, $service->id, $activity->id, $date, $materialsUsed, $materialsRecovered);

                $activity->forceFill([
                    'status' => $status,
                    'started_at' => $activity->started_at ?? $timestamp,
                    'completed_at' => $status === 'completed' ? $timestamp : null,
                    'updated_by' => $authenticatedActor->id,
                ])->save();
                MaintenanceActivityEvent::create([
                    'maintenance_activity_id' => $activity->id,
                    'maintenance_activity_progress_id' => $progress->id,
                    'operation' => 'progress_added',
                    'after_values' => [
                        'execution_date' => $progress->execution_date->toDateString(),
                        'quantity' => $progress->quantity,
                        'maintenance_period_id' => $period->id,
                        'status' => $activity->status,
                        'completed_at' => $activity->completed_at?->toDateTimeString(),
                    ],
                    'created_by' => $authenticatedActor->id,
                ]);

                return $progress;
            }, attempts: 3);
        } catch (Throwable $exception) {
            app(InventoryConcurrencyFailure::class)->rethrowIfTransient($exception);
        }
    }

    /** @param array<string, mixed> $data
     * @param  array<int, UploadedFile>  $photos
     * @param  array<int, array{material_id: int|string, quantity: int|float|string, observations?: ?string}>  $materialsUsed
     */
    public function addProgressWithPhotos(User $actor, int $serviceId, int $activityId, array $data, array $photos, array $materialsUsed = [], array $materialsRecovered = []): MaintenanceActivityProgress
    {
        if ($photos === []) {
            return $this->addProgress($actor, $serviceId, $activityId, $data, $materialsUsed, $materialsRecovered);
        }

        try {
            return DB::transaction(function () use ($actor, $serviceId, $activityId, $data, $photos, $materialsUsed, $materialsRecovered): MaintenanceActivityProgress {
                $progress = $this->addProgress($actor, $serviceId, $activityId, $data, $materialsUsed, $materialsRecovered);

                app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $serviceId, $activityId, $progress->id, $photos);

                return $progress;
            });
        } catch (Throwable $exception) {
            app(InventoryConcurrencyFailure::class)->rethrowIfTransient($exception);
        }
    }

    public function complete(User $actor, int $serviceId, int $activityId): MaintenanceActivity
    {
        return DB::transaction(function () use ($actor, $serviceId, $activityId): MaintenanceActivity {
            $service = MaintenanceService::query()->lockForUpdate()->findOrFail($serviceId);
            $authenticatedActor = User::query()->findOrFail($actor->id);
            Gate::forUser($authenticatedActor)->authorize('operate', [$service, 'maintenance.activity.create']);
            $activity = $service->activities()->lockForUpdate()->findOrFail($activityId);
            if (! in_array($activity->status, ['pending', 'in_progress'], true)) {
                throw ValidationException::withMessages(['activity' => 'La actividad ya está completada.']);
            }

            $progress = $activity->progresses()->orderByDesc('execution_date')->orderByDesc('id')->lockForUpdate()->firstOrFail();
            $period = MaintenancePeriod::query()->lockForUpdate()->findOrFail($progress->maintenance_period_id);
            if ($period->status !== MaintenancePeriodStatus::Open) {
                throw ValidationException::withMessages(['period' => 'La actividad sólo se puede finalizar con su último periodo abierto.']);
            }

            $previousStatus = $activity->status;
            $timestamp = now();
            $activity->forceFill([
                'status' => 'completed',
                'started_at' => $activity->started_at ?? $timestamp,
                'completed_at' => $timestamp,
                'updated_by' => $authenticatedActor->id,
            ])->save();
            MaintenanceActivityEvent::create([
                'maintenance_activity_id' => $activity->id,
                'operation' => 'completed',
                'before_values' => ['status' => $previousStatus],
                'after_values' => ['status' => $activity->status, 'completed_at' => $activity->completed_at?->toDateTimeString()],
                'created_by' => $authenticatedActor->id,
            ]);

            return $activity;
        });
    }

    /** @param array<string, mixed> $data */
    private function statusFromCompletion(array $data): string
    {
        $completion = $data['completion'] ?? 'completed';
        if (! in_array($completion, ['completed', 'in_progress'], true)) {
            throw ValidationException::withMessages(['completion' => 'Indique si el trabajo quedó terminado o continuará otro día.']);
        }

        return $completion;
    }

    /** @param array<int, array{material_id: int|string, quantity: int|float|string, observations?: ?string}> $materialsUsed
     * @return array<int, array{material_id: int, quantity: string, observations: ?string}>
     */
    private function validateMaterialsUsed(array $materialsUsed): array
    {
        if ($materialsUsed === []) {
            return [];
        }

        $validated = Validator::make(['materials_used' => $materialsUsed], [
            'materials_used' => ['array'],
            'materials_used.*' => ['required', 'array:material_id,quantity,observations'],
            'materials_used.*.material_id' => ['required', 'integer', 'min:1'],
            'materials_used.*.quantity' => ['required', 'numeric', 'decimal:0,3'],
            'materials_used.*.observations' => ['nullable', 'string', 'max:65535'],
        ], [
            'materials_used.*.quantity.decimal' => 'La cantidad de material admite hasta tres decimales.',
        ])->validate();

        return collect($validated['materials_used'])
            ->map(fn (array $line): array => [
                'material_id' => (int) $line['material_id'],
                'quantity' => (string) $line['quantity'],
                'observations' => $line['observations'] ?? null,
            ])
            ->sortBy('material_id')
            ->values()
            ->all();
    }

    /** @param array<int, array{material_id: int|string, quantity: int|float|string, observations?: ?string}> $materialsRecovered
     * @return array<int, array{material_id: int, quantity: string, observations: ?string}>
     */
    private function validateMaterialsRecovered(array $materialsRecovered): array
    {
        if ($materialsRecovered === []) {
            return [];
        }

        $validated = Validator::make(['materials_recovered' => $materialsRecovered], [
            'materials_recovered' => ['array'],
            'materials_recovered.*' => ['required', 'array:material_id,quantity,observations'],
            'materials_recovered.*.material_id' => ['required', 'integer', 'min:1'],
            'materials_recovered.*.quantity' => ['required', 'numeric', 'decimal:0,3'],
            'materials_recovered.*.observations' => ['nullable', 'string', 'max:65535'],
        ], [
            'materials_recovered.*.quantity.decimal' => 'La cantidad recuperada admite hasta tres decimales.',
        ])->validate();

        return collect($validated['materials_recovered'])
            ->map(fn (array $line): array => [
                'material_id' => (int) $line['material_id'],
                'quantity' => (string) $line['quantity'],
                'observations' => $line['observations'] ?? null,
            ])
            ->sortBy('material_id')
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array{material_id: int, quantity: string, observations: ?string}>  $materialsUsed
     * @param  array<int, array{material_id: int, quantity: string, observations: ?string}>  $materialsRecovered
     */
    private function registerMaterialMovements(User $actor, int $serviceId, int $activityId, CarbonImmutable $date, array $materialsUsed, array $materialsRecovered): void
    {
        $operations = collect($materialsUsed)->map(fn (array $line): array => ['type' => 'exit', ...$line])
            ->merge(collect($materialsRecovered)->map(fn (array $line): array => ['type' => 'entry', ...$line]))
            ->sort(fn (array $first, array $second): int => ($first['material_id'] <=> $second['material_id'])
                ?: strcmp($first['type'], $second['type']))
            ->values();

        foreach ($operations as $operation) {
            if ($operation['type'] === 'exit') {
                app(InventoryExitRegistration::class)->register(
                    $actor,
                    $serviceId,
                    $activityId,
                    $operation['material_id'],
                    $operation['quantity'],
                    $date->toDateString(),
                    $operation['observations'],
                );

                continue;
            }

            app(InventoryEntryRegistration::class)->register(
                $actor,
                $serviceId,
                $operation['material_id'],
                $operation['quantity'],
                $date->toDateString(),
                $operation['observations'],
                $activityId,
            );
        }
    }
}
