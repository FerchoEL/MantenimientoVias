<?php

namespace App\Models;

use Database\Factories\MaintenanceFindingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

#[Fillable(['maintenance_service_id', 'maintenance_period_id', 'detected_at', 'description', 'created_by', 'track_id', 'track_section_id', 'track_switch_id'])]
class MaintenanceFinding extends Model
{
    /** @use HasFactory<MaintenanceFindingFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (self $finding): void {
            Validator::make($finding->getAttributes(), [
                'maintenance_service_id' => ['required', 'integer', 'exists:maintenance_services,id'],
                'maintenance_period_id' => ['required', 'integer', 'exists:maintenance_periods,id'],
                'detected_at' => ['required', 'date'],
                'description' => ['required', 'string'],
                'created_by' => ['required', 'integer', 'exists:users,id'],
                'track_id' => ['nullable', 'integer', 'exists:tracks,id'],
                'track_section_id' => ['nullable', 'integer', 'exists:track_sections,id'],
                'track_switch_id' => ['nullable', 'integer', 'exists:track_switches,id'],
            ])->validate();

            $finding->assertPeriodBelongsToService();
            $finding->assertLocationBelongsToServicePlant();
        });

        static::deleting(function (): void {
            throw ValidationException::withMessages([
                'finding' => 'No se pueden eliminar hallazgos; se debe conservar su histórico.',
            ]);
        });
    }

    private function assertPeriodBelongsToService(): void
    {
        $period = $this->period()->firstOrFail();
        if ($period->maintenance_service_id !== $this->maintenance_service_id) {
            throw ValidationException::withMessages([
                'maintenance_period_id' => 'El periodo debe pertenecer al mismo servicio que el hallazgo.',
            ]);
        }

        if ($this->detected_at->lt($period->start_date) || $this->detected_at->gt($period->end_date)) {
            throw ValidationException::withMessages([
                'detected_at' => 'La fecha de detección debe corresponder al periodo del hallazgo.',
            ]);
        }
    }

    private function assertLocationBelongsToServicePlant(): void
    {
        if ($this->track_id === null && $this->track_section_id === null && $this->track_switch_id === null) {
            return;
        }

        if ($this->track_switch_id !== null && ($this->track_id !== null || $this->track_section_id !== null)) {
            throw ValidationException::withMessages([
                'track_switch_id' => 'Un hallazgo no puede referir simultáneamente una vía o tramo y un cambio de vía.',
            ]);
        }

        $servicePlantId = $this->service()->value('plant_id');
        if ($this->track_switch_id !== null) {
            $trackSwitch = $this->trackSwitch()->firstOrFail();
            if ($trackSwitch->plant_id !== $servicePlantId) {
                throw ValidationException::withMessages([
                    'track_switch_id' => 'El cambio de vía debe pertenecer a la planta del servicio.',
                ]);
            }

            return;
        }

        if ($this->track_id === null) {
            throw ValidationException::withMessages([
                'track_id' => 'La vía es obligatoria cuando se registra un tramo.',
            ]);
        }

        if ($this->track_section_id === null) {
            throw ValidationException::withMessages([
                'track_section_id' => 'El tramo es obligatorio cuando se registra una vía.',
            ]);
        }

        $track = $this->track()->firstOrFail();
        $section = $this->section()->firstOrFail();

        if ($track->plant_id !== $servicePlantId) {
            throw ValidationException::withMessages([
                'track_id' => 'La vía debe pertenecer a la planta del servicio.',
            ]);
        }

        if ($section->track_id !== $track->id) {
            throw ValidationException::withMessages([
                'track_section_id' => 'El tramo debe pertenecer a la vía seleccionada.',
            ]);
        }
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(MaintenanceService::class, 'maintenance_service_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(MaintenancePeriod::class, 'maintenance_period_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(TrackSection::class, 'track_section_id');
    }

    public function trackSwitch(): BelongsTo
    {
        return $this->belongsTo(TrackSwitch::class);
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(MaintenanceFindingEvidence::class)->orderBy('sort_order')->orderBy('id');
    }

    protected function casts(): array
    {
        return ['detected_at' => 'date', 'resolved_at' => 'datetime'];
    }
}
