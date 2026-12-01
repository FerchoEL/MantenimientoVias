<?php

namespace App;

use App\Models\MaintenanceActivity;
use App\Models\MaintenanceActivityConcept;
use App\Models\MaintenanceActivityEvent;
use App\Models\MaintenanceActivityProgress;
use App\Models\MaintenanceActivitySuboption;
use App\Models\MaintenanceService;
use App\Models\MaintenanceUnit;
use App\Models\Track;
use App\Models\TrackSection;
use App\Models\TrackSwitch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class MaintenanceActivityCapture
{
    /** @param array<string, mixed> $data */
    public function create(User $actor, int $serviceId, array $data): MaintenanceActivity
    {
        return DB::transaction(function () use ($actor, $serviceId, $data): MaintenanceActivity {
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
            $trackId = array_key_exists('track_id', $data) ? $data['track_id'] : $item?->track_id;
            $sectionId = array_key_exists('track_section_id', $data) ? $data['track_section_id'] : $item?->track_section_id;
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
            $activity = $service->activities()->create([
                'maintenance_work_program_item_id' => $item?->id, 'maintenance_activity_concept_id' => $conceptId,
                'maintenance_activity_suboption_id' => $suboptionId, 'maintenance_unit_id' => $unitId,
                'track_id' => $trackId, 'track_section_id' => $sectionId, 'track_switch_id' => $switchId,
                'origin' => $item ? 'programmed' : 'unprogrammed', 'status' => 'pending', 'responsible_id' => $data['responsible_id'],
                'program_revision' => $item ? $program->revision : null, 'planned_quantity_reference' => $item?->quantity,
                'program_snapshot' => $item?->planningSnapshot(), 'deviation_reason' => $deviationReason, 'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id, 'updated_by' => $actor->id,
            ]);
            $progress = MaintenanceActivityProgress::create(['maintenance_activity_id' => $activity->id, 'maintenance_period_id' => $period->id, 'execution_date' => $date, 'quantity' => $data['quantity'], 'captured_by' => $actor->id, 'notes' => $data['notes'] ?? null, 'created_by' => $actor->id, 'updated_by' => $actor->id]);
            MaintenanceActivityEvent::create(['maintenance_activity_id' => $activity->id, 'maintenance_activity_progress_id' => $progress->id, 'operation' => 'created', 'after_values' => array_filter(['status' => 'pending', 'origin' => $activity->origin, 'deviation_reason' => $activity->deviation_reason], fn (mixed $value): bool => $value !== null), 'created_by' => $actor->id]);

            return $activity;
        });
    }

    /** @param array<string, mixed> $data */
    public function addProgress(User $actor, int $serviceId, int $activityId, array $data): MaintenanceActivityProgress
    {
        return DB::transaction(function () use ($actor, $serviceId, $activityId, $data): MaintenanceActivityProgress {
            $service = MaintenanceService::query()->lockForUpdate()->findOrFail($serviceId);
            $authenticatedActor = User::query()->findOrFail($actor->id);
            Gate::forUser($authenticatedActor)->authorize('operate', [$service, 'maintenance.activity.create']);
            $activity = $service->activities()->lockForUpdate()->findOrFail($activityId);
            if ($activity->status !== 'pending') {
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
            MaintenanceActivityEvent::create([
                'maintenance_activity_id' => $activity->id,
                'maintenance_activity_progress_id' => $progress->id,
                'operation' => 'progress_added',
                'after_values' => [
                    'execution_date' => $progress->execution_date->toDateString(),
                    'quantity' => $progress->quantity,
                    'maintenance_period_id' => $period->id,
                ],
                'created_by' => $authenticatedActor->id,
            ]);

            return $progress;
        });
    }
}
