<?php

namespace App\Models;

use Database\Factories\MaintenanceActivityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

#[Fillable(['maintenance_service_id', 'maintenance_work_program_item_id', 'maintenance_activity_concept_id', 'maintenance_activity_suboption_id', 'maintenance_unit_id', 'track_id', 'track_section_id', 'track_switch_id', 'origin', 'status', 'responsible_id', 'program_revision', 'planned_quantity_reference', 'program_snapshot', 'deviation_reason', 'notes', 'started_at', 'completed_at', 'cancelled_by', 'cancelled_at', 'cancellation_reason', 'created_by', 'updated_by'])]
class MaintenanceActivity extends Model
{
    /** @use HasFactory<MaintenanceActivityFactory> */
    use HasFactory;

    protected $attributes = ['origin' => 'programmed', 'status' => 'pending'];

    protected static function booted(): void
    {
        static::saving(function (self $activity): void {
            Validator::make($activity->getAttributes(), [
                'maintenance_service_id' => ['required', 'integer', 'exists:maintenance_services,id'],
                'maintenance_activity_concept_id' => ['required', 'integer', 'exists:maintenance_activity_concepts,id'],
                'maintenance_unit_id' => ['required', 'integer', 'exists:maintenance_units,id'],
                'responsible_id' => ['required', 'integer', 'exists:users,id'],
                'origin' => ['required', 'string', 'max:30'],
                'status' => ['required', Rule::in(['pending', 'in_progress', 'completed'])],
                'created_by' => ['required', 'integer', 'exists:users,id'],
                'updated_by' => ['required', 'integer', 'exists:users,id'],
            ])->validate();

            $activity->captureHistoricalReferences();
            $activity->assertProgramItemBelongsToService();
        });
    }

    private function captureHistoricalReferences(): void
    {
        $concept = $this->concept()->firstOrFail();
        $suboption = $this->suboption()->first();
        $unit = $this->unit()->firstOrFail();

        foreach ([
            'concept_code' => $concept->code,
            'concept_name' => $concept->name,
            'suboption_name' => $suboption?->name,
            'unit_name' => $unit->name,
            'unit_symbol' => $unit->symbol,
            'track_name' => $this->track()->value('name'),
            'track_section_name' => $this->section()->value('name'),
            'track_switch_name' => $this->trackSwitch()->value('name'),
        ] as $column => $value) {
            if (! $this->exists || $this->isDirty($this->referenceForHistoricalColumn($column))) {
                $this->setAttribute($column, $value);
            }
        }
    }

    private function referenceForHistoricalColumn(string $column): string
    {
        return match ($column) {
            'concept_code', 'concept_name' => 'maintenance_activity_concept_id',
            'suboption_name' => 'maintenance_activity_suboption_id',
            'unit_name', 'unit_symbol' => 'maintenance_unit_id',
            'track_name' => 'track_id',
            'track_section_name' => 'track_section_id',
            'track_switch_name' => 'track_switch_id',
        };
    }

    private function assertProgramItemBelongsToService(): void
    {
        $item = $this->programItem()->first();
        if ($item && $item->maintenance_service_id !== $this->maintenance_service_id) {
            throw ValidationException::withMessages(['maintenance_work_program_item_id' => 'La partida programada debe pertenecer al mismo servicio que la actividad.']);
        }
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(MaintenanceService::class, 'maintenance_service_id');
    }

    public function programItem(): BelongsTo
    {
        return $this->belongsTo(MaintenanceWorkProgramItem::class, 'maintenance_work_program_item_id');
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

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function progresses(): HasMany
    {
        return $this->hasMany(MaintenanceActivityProgress::class);
    }

    public function inventoryMovements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(MaintenanceActivityEvent::class);
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(MaintenanceActivityEvidence::class)->orderBy('sort_order')->orderBy('id');
    }

    protected function casts(): array
    {
        return ['planned_quantity_reference' => 'decimal:2', 'program_snapshot' => 'array', 'started_at' => 'datetime', 'completed_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }
}
