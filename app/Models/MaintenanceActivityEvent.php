<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

#[Fillable(['maintenance_activity_id', 'maintenance_activity_progress_id', 'operation', 'before_values', 'after_values', 'reason', 'created_by'])]
class MaintenanceActivityEvent extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw ValidationException::withMessages(['history' => 'Los eventos de actividad son inmutables.']);
        });
        static::deleting(function (): void {
            throw ValidationException::withMessages(['history' => 'Los eventos de actividad no se pueden eliminar.']);
        });
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(MaintenanceActivity::class, 'maintenance_activity_id');
    }

    public function progress(): BelongsTo
    {
        return $this->belongsTo(MaintenanceActivityProgress::class, 'maintenance_activity_progress_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected function casts(): array
    {
        return ['before_values' => 'array', 'after_values' => 'array'];
    }
}
