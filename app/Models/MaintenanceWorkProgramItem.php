<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

#[Fillable(['maintenance_activity_concept_id', 'maintenance_activity_suboption_id', 'maintenance_unit_id', 'quantity', 'track_id', 'track_section_id', 'track_switch_id', 'notes', 'sort_order'])]
class MaintenanceWorkProgramItem extends Model
{
    use HasFactory;

    protected $attributes = ['sort_order' => 0, 'status' => 'planned'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'sort_order' => 'integer', 'cancelled_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $item): void {
            Validator::make($item->getAttributes(), [
                'maintenance_service_id' => ['required', 'integer', 'exists:maintenance_services,id'],
                'maintenance_activity_concept_id' => ['required', 'integer', 'exists:maintenance_activity_concepts,id'],
                'maintenance_activity_suboption_id' => ['nullable', 'integer', 'exists:maintenance_activity_suboptions,id'],
                'maintenance_unit_id' => ['required', 'integer', 'exists:maintenance_units,id'],
                'quantity' => ['required', 'numeric', 'gt:0', 'max:9999999999.99', 'decimal:0,2'],
                'sort_order' => ['required', 'integer', 'min:0', 'max:2147483647'],
                'notes' => ['nullable', 'string', 'max:5000'],
                'track_id' => ['nullable', 'integer', 'exists:tracks,id'],
                'track_section_id' => ['nullable', 'integer', 'exists:track_sections,id'],
                'track_switch_id' => ['nullable', 'integer', 'exists:track_switches,id'],
                'created_by' => ['required', 'integer', 'exists:users,id'],
                'updated_by' => ['required', 'integer', 'exists:users,id'],
                'status' => ['required', 'in:planned,cancelled'],
                'cancelled_by' => ['nullable', 'integer', 'exists:users,id'],
                'cancelled_at' => ['nullable', 'date'],
                'cancellation_reason' => ['nullable', 'string', 'max:1000'],
            ])->validate();
            if ($item->exists && $item->isDirty(['maintenance_service_id', 'created_by'])) {
                throw ValidationException::withMessages(['maintenance_service_id' => 'No se puede cambiar el servicio ni el creador de una partida.']);
            }
            $concept = $item->concept()->with('category')->firstOrFail();
            $suboption = $item->suboption()->first();
            $unit = $item->unit()->firstOrFail();
            if ($item->isDirty('maintenance_activity_concept_id') && (! $concept->active || ! $concept->category->active)) {
                throw ValidationException::withMessages(['maintenance_activity_concept_id' => 'Seleccione un concepto y categoría activos.']);
            }
            if ($suboption && ($suboption->maintenance_activity_concept_id !== $concept->id
                || ($item->isDirty(['maintenance_activity_suboption_id', 'maintenance_activity_concept_id']) && ! $suboption->active))) {
                throw ValidationException::withMessages(['maintenance_activity_suboption_id' => 'La subopción debe pertenecer al concepto y estar activa para una nueva selección.']);
            }
            if ($item->isDirty('maintenance_unit_id') && ! $unit->active) {
                throw ValidationException::withMessages(['maintenance_unit_id' => 'Seleccione una unidad activa.']);
            }
            $item->validateLocation();
            foreach ([
                'maintenance_activity_concept_id' => ['concept_code' => $concept->code, 'concept_name' => $concept->name],
                'maintenance_activity_suboption_id' => ['suboption_name' => $suboption?->name],
                'maintenance_unit_id' => ['unit_name' => $unit->name, 'unit_symbol' => $unit->symbol],
            ] as $reference => $labels) {
                foreach ($labels as $column => $value) {
                    $item->setAttribute($column, ! $item->exists || $item->isDirty($reference) ? $value : $item->getRawOriginal($column));
                }
            }
        });
        static::deleting(function (): void {
            throw ValidationException::withMessages(['program' => 'No se pueden eliminar partidas del programa; se conserva su histórico.']);
        });
    }

    private function validateLocation(): void
    {
        if ($this->track_switch_id !== null && ($this->track_id !== null || $this->track_section_id !== null)) {
            throw ValidationException::withMessages(['track_switch_id' => 'Seleccione Vía con Tramo o Cambio de vía, no ambos.']);
        }
        $plantId = $this->service()->firstOrFail()->plant_id;
        $track = $this->track()->first();
        $section = $this->section()->with('track')->first();
        $trackSwitch = $this->trackSwitch()->first();

        if ($track !== null && $section !== null && $section->track_id !== $track->id) {
            throw ValidationException::withMessages(['track_section_id' => 'El Tramo debe pertenecer a la Vía seleccionada.']);
        }

        foreach (['track_id' => $track, 'track_section_id' => $section, 'track_switch_id' => $trackSwitch] as $key => $location) {
            if (! $location) {
                continue;
            }
            $plant = $location instanceof TrackSection ? $location->track->plant_id : $location->plant_id;
            $active = $location->active && (! $location instanceof TrackSection || $location->track->active);
            if ($plant !== $plantId || ($this->isDirty($key) && ! $active)) {
                throw ValidationException::withMessages([$key => 'La ubicación debe pertenecer a la planta del servicio y estar activa para una nueva selección.']);
            }
        }
    }

    public function assertReadyForActivation(): void
    {
        $concept = $this->concept()->with('category')->firstOrFail();
        $unit = $this->unit()->firstOrFail();
        $suboption = $this->suboption()->first();
        if (! $concept->active || ! $concept->category->active || ! $unit->active || ($suboption && (! $suboption->active || $suboption->maintenance_activity_concept_id !== $concept->id))) {
            throw ValidationException::withMessages(['program' => 'Las partidas vigentes deben conservar conceptos, subopciones y unidades activas y compatibles para activar el programa.']);
        }
        $this->validateLocation();
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(MaintenanceService::class, 'maintenance_service_id');
    }

    public function concept(): BelongsTo
    {
        return $this->belongsTo(MaintenanceActivityConcept::class, 'maintenance_activity_concept_id');
    }

    public function suboption(): BelongsTo
    {
        return $this->belongsTo(MaintenanceActivitySuboption::class, 'maintenance_activity_suboption_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(MaintenanceUnit::class, 'maintenance_unit_id');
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(MaintenanceActivity::class);
    }

    /** @return array<string, mixed> */
    public function planningSnapshot(): array
    {
        return collect(['id', 'maintenance_service_id', 'maintenance_activity_concept_id', 'maintenance_activity_suboption_id', 'maintenance_unit_id', 'quantity', 'track_id', 'track_section_id', 'track_switch_id', 'notes', 'sort_order', 'status', 'cancelled_by', 'cancelled_at', 'cancellation_reason', 'concept_code', 'concept_name', 'suboption_name', 'unit_name', 'unit_symbol'])
            ->mapWithKeys(fn (string $attribute): array => [$attribute => $this->getRawOriginal($attribute) ?? $this->getAttribute($attribute)])
            ->all();
    }
}
