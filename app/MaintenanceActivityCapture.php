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
            $period = $service->periods()->lockForUpdate()->where('status', MaintenancePeriodStatus::Open)
                ->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)->first();
            if (! $period) {
                throw ValidationException::withMessages(['execution_date' => 'La fecha debe pertenecer a un periodo abierto del Servicio.']);
            }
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
            $trackId = $item?->track_id ?? ($data['track_id'] ?? null);
            $sectionId = $item?->track_section_id ?? ($data['track_section_id'] ?? null);
            $switchId = $item?->track_switch_id ?? ($data['track_switch_id'] ?? null);
            if ($suboptionId !== null && ! MaintenanceActivitySuboption::query()->whereKey($suboptionId)->where('maintenance_activity_concept_id', $conceptId)->where('active', true)->exists()) {
                throw ValidationException::withMessages(['maintenance_activity_suboption_id' => 'La subopción debe pertenecer al concepto y estar activa.']);
            }
            if (collect([$trackId, $sectionId, $switchId])->filter()->count() > 1) {
                throw ValidationException::withMessages(['track_id' => 'Seleccione una sola ubicación: vía, tramo o cambio.']);
            }
            if (($trackId && ! Track::query()->whereKey($trackId)->where('plant_id', $service->plant_id)->where('active', true)->exists()) || ($sectionId && ! TrackSection::query()->whereKey($sectionId)->where('active', true)->whereHas('track', fn ($track) => $track->where('plant_id', $service->plant_id)->where('active', true))->exists()) || ($switchId && ! TrackSwitch::query()->whereKey($switchId)->where('plant_id', $service->plant_id)->where('active', true)->exists())) {
                throw ValidationException::withMessages(['track_id' => 'La ubicación debe pertenecer a la planta del Servicio y estar activa.']);
            }
            $activity = $service->activities()->create([
                'maintenance_work_program_item_id' => $item?->id, 'maintenance_activity_concept_id' => $conceptId,
                'maintenance_activity_suboption_id' => $suboptionId, 'maintenance_unit_id' => $unitId,
                'track_id' => $trackId, 'track_section_id' => $sectionId, 'track_switch_id' => $switchId,
                'origin' => $item ? 'programmed' : 'unprogrammed', 'status' => 'pending', 'responsible_id' => $data['responsible_id'],
                'program_revision' => $item ? $program->revision : null, 'planned_quantity_reference' => $item?->quantity,
                'program_snapshot' => $item?->planningSnapshot(), 'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id, 'updated_by' => $actor->id,
            ]);
            $progress = MaintenanceActivityProgress::create(['maintenance_activity_id' => $activity->id, 'maintenance_period_id' => $period->id, 'execution_date' => $date, 'quantity' => $data['quantity'], 'captured_by' => $actor->id, 'notes' => $data['notes'] ?? null, 'created_by' => $actor->id, 'updated_by' => $actor->id]);
            MaintenanceActivityEvent::create(['maintenance_activity_id' => $activity->id, 'maintenance_activity_progress_id' => $progress->id, 'operation' => 'created', 'after_values' => ['status' => 'pending', 'origin' => $activity->origin], 'created_by' => $actor->id]);

            return $activity;
        });
    }
}
