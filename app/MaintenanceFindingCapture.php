<?php

namespace App;

use App\Models\MaintenanceFinding;
use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\Track;
use App\Models\TrackSection;
use App\Models\TrackSwitch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class MaintenanceFindingCapture
{
    public function resolve(User $actor, int $serviceId, int $findingId): MaintenanceFinding
    {
        return DB::transaction(function () use ($actor, $serviceId, $findingId): MaintenanceFinding {
            $service = MaintenanceService::query()->lockForUpdate()->findOrFail($serviceId);
            $authenticatedActor = User::query()->findOrFail($actor->id);
            $finding = $service->findings()->lockForUpdate()->findOrFail($findingId);
            Gate::forUser($authenticatedActor)->authorize('resolve', $finding);

            if ($finding->resolved_at !== null) {
                throw ValidationException::withMessages(['finding' => 'El hallazgo ya fue marcado como atendido.']);
            }

            $date = CarbonImmutable::now(config('app.timezone'));
            $periods = $service->periods()->whereDate('start_date', '<=', $date->toDateString())
                ->whereDate('end_date', '>=', $date->toDateString())->lockForUpdate()->get();

            if ($periods->count() !== 1 || $periods->first()->status !== MaintenancePeriodStatus::Open) {
                throw ValidationException::withMessages(['finding' => 'La atención requiere un Periodo abierto vigente del Servicio.']);
            }

            $this->assertSupervisorAssignment($authenticatedActor, $service, $date->startOfDay());
            $finding->resolved_at = $date;
            $finding->resolved_by = $authenticatedActor->id;
            $finding->save();

            return $finding;
        });
    }

    /** @param array<string, mixed> $data
     * @param  array<int, UploadedFile>  $photos
     */
    public function createWithPhotos(User $actor, int $serviceId, array $data, array $photos): MaintenanceFinding
    {
        if ($photos === []) {
            return $this->create($actor, $serviceId, $data);
        }

        return DB::transaction(function () use ($actor, $serviceId, $data, $photos): MaintenanceFinding {
            $finding = $this->create($actor, $serviceId, $data);
            app(MaintenanceFindingEvidenceUpload::class)->upload($actor, $serviceId, $finding->id, $photos);

            return $finding;
        });
    }

    /** @param array<string, mixed> $data */
    public function create(User $actor, int $serviceId, array $data): MaintenanceFinding
    {
        return DB::transaction(function () use ($actor, $serviceId, $data): MaintenanceFinding {
            $service = MaintenanceService::query()->lockForUpdate()->findOrFail($serviceId);
            $authenticatedActor = User::query()->findOrFail($actor->id);
            Gate::forUser($authenticatedActor)->authorize('operate', [$service, 'maintenance.finding.create']);

            $date = $this->detectedDate($data);
            $period = $this->period($service, $data['maintenance_period_id'] ?? null);
            $this->assertPeriodCanReceiveFindings($period, $date);
            $this->assertSupervisorAssignment($authenticatedActor, $service, $date);

            [$trackId, $sectionId, $switchId] = $this->location($service, $data);
            $description = trim((string) ($data['description'] ?? ''));
            if ($description === '') {
                throw ValidationException::withMessages([
                    'description' => 'La descripción del hallazgo es obligatoria.',
                ]);
            }
            if (mb_strlen($description) > 65535) {
                throw ValidationException::withMessages([
                    'description' => 'La descripción del hallazgo no puede exceder 65535 caracteres.',
                ]);
            }

            return MaintenanceFinding::query()->create([
                'maintenance_service_id' => $service->id,
                'maintenance_period_id' => $period->id,
                'detected_at' => $date,
                'description' => $description,
                'created_by' => $authenticatedActor->id,
                'track_id' => $trackId,
                'track_section_id' => $sectionId,
                'track_switch_id' => $switchId,
            ]);
        });
    }

    /** @param array<string, mixed> $data */
    private function detectedDate(array $data): CarbonImmutable
    {
        if (blank($data['detected_at'] ?? null)) {
            throw ValidationException::withMessages([
                'detected_at' => 'La fecha de detección es obligatoria.',
            ]);
        }

        try {
            $date = CarbonImmutable::parse($data['detected_at'])->startOfDay();
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'detected_at' => 'La fecha de detección no es válida.',
            ]);
        }

        if ($date->isAfter(today()->startOfDay())) {
            throw ValidationException::withMessages([
                'detected_at' => 'La fecha de detección no puede ser futura.',
            ]);
        }

        return $date;
    }

    private function period(MaintenanceService $service, mixed $periodId): MaintenancePeriod
    {
        $period = $service->periods()->lockForUpdate()->whereKey($periodId)->first();
        if ($period === null) {
            throw ValidationException::withMessages([
                'maintenance_period_id' => 'Seleccione un periodo del Servicio.',
            ]);
        }

        return $period;
    }

    private function assertPeriodCanReceiveFindings(MaintenancePeriod $period, CarbonImmutable $date): void
    {
        if ($period->status !== MaintenancePeriodStatus::Open) {
            throw ValidationException::withMessages([
                'maintenance_period_id' => 'El Periodo no admite nuevos hallazgos.',
            ]);
        }

        if ($date->lt($period->start_date) || $date->gt($period->end_date)) {
            throw ValidationException::withMessages([
                'detected_at' => 'La fecha de detección debe pertenecer al periodo seleccionado.',
            ]);
        }
    }

    private function assertSupervisorAssignment(User $actor, MaintenanceService $service, CarbonImmutable $date): void
    {
        if (! $actor->hasRole('Supervisor', 'web')) {
            return;
        }

        $isAssigned = $service->supervisorAssignments()
            ->where('user_id', $actor->id)
            ->where('active', true)
            ->whereDate('start_date', '<=', $date)
            ->where(fn (Builder $query): Builder => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $date))
            ->exists();

        if (! $isAssigned) {
            throw ValidationException::withMessages([
                'detected_at' => 'La fecha debe estar dentro de una asignación vigente del Supervisor.',
            ]);
        }
    }

    /** @param array<string, mixed> $data
     * @return array{?int, ?int, ?int}
     */
    private function location(MaintenanceService $service, array $data): array
    {
        $trackId = filled($data['track_id'] ?? null) ? (int) $data['track_id'] : null;
        $sectionId = filled($data['track_section_id'] ?? null) ? (int) $data['track_section_id'] : null;
        $switchId = filled($data['track_switch_id'] ?? null) ? (int) $data['track_switch_id'] : null;

        if ($trackId === null && $sectionId === null && $switchId === null) {
            return [null, null, null];
        }

        if ($switchId !== null && ($trackId !== null || $sectionId !== null)) {
            throw ValidationException::withMessages([
                'track_switch_id' => 'Seleccione una sola ubicación: vía con tramo o cambio de vía.',
            ]);
        }

        if ($switchId !== null) {
            $validSwitch = TrackSwitch::query()->whereKey($switchId)->where('plant_id', $service->plant_id)->where('active', true)->exists();
            if (! $validSwitch) {
                throw ValidationException::withMessages([
                    'track_switch_id' => 'El cambio de vía debe pertenecer a la planta del Servicio y estar activo.',
                ]);
            }

            return [null, null, $switchId];
        }

        if ($trackId === null || $sectionId === null) {
            throw ValidationException::withMessages([
                'track_section_id' => 'Seleccione una vía con su tramo.',
            ]);
        }

        $track = Track::query()->whereKey($trackId)->where('plant_id', $service->plant_id)->where('active', true)->first();
        $section = TrackSection::query()->whereKey($sectionId)->where('track_id', $trackId)->where('active', true)->first();
        if ($track === null || $section === null) {
            throw ValidationException::withMessages([
                'track_section_id' => 'El tramo debe pertenecer a una vía activa de la planta del Servicio.',
            ]);
        }

        return [$track->id, $section->id, null];
    }
}
