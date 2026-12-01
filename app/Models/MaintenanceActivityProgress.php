<?php

namespace App\Models;

use Database\Factories\MaintenanceActivityProgressFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

#[Fillable(['maintenance_activity_id', 'maintenance_period_id', 'execution_date', 'quantity', 'captured_by', 'notes', 'created_by', 'updated_by'])]
class MaintenanceActivityProgress extends Model
{
    /** @use HasFactory<MaintenanceActivityProgressFactory> */
    use HasFactory;

    protected $table = 'maintenance_activity_progresses';

    protected static function booted(): void
    {
        static::saving(function (self $progress): void {
            Validator::make($progress->getAttributes(), [
                'maintenance_activity_id' => ['required', 'integer', 'exists:maintenance_activities,id'],
                'maintenance_period_id' => ['required', 'integer', 'exists:maintenance_periods,id'],
                'execution_date' => ['required', 'date'],
                'quantity' => ['required', 'numeric', 'gt:0', 'max:9999999999.99', 'decimal:0,2'],
                'captured_by' => ['required', 'integer', 'exists:users,id'],
                'created_by' => ['required', 'integer', 'exists:users,id'],
                'updated_by' => ['required', 'integer', 'exists:users,id'],
            ])->validate();

            $activity = $progress->activity()->firstOrFail();
            $period = $progress->period()->firstOrFail();
            if ($activity->maintenance_service_id !== $period->maintenance_service_id) {
                throw ValidationException::withMessages(['maintenance_period_id' => 'El periodo debe pertenecer al mismo servicio que la actividad.']);
            }
        });
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(MaintenanceActivity::class, 'maintenance_activity_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(MaintenancePeriod::class, 'maintenance_period_id');
    }

    public function capturer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'captured_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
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
        return ['execution_date' => 'date', 'quantity' => 'decimal:2'];
    }
}
