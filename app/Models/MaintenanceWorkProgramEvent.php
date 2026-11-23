<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

#[Fillable(['maintenance_work_program_id', 'maintenance_work_program_item_id', 'operation', 'revision', 'before_values', 'after_values', 'reason', 'created_by'])]
class MaintenanceWorkProgramEvent extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw ValidationException::withMessages(['history' => 'Los eventos del programa son inmutables.']);
        });
        static::deleting(function (): void {
            throw ValidationException::withMessages(['history' => 'Los eventos del programa no se pueden eliminar.']);
        });
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(MaintenanceWorkProgram::class, 'maintenance_work_program_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(MaintenanceWorkProgramItem::class, 'maintenance_work_program_item_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected function casts(): array
    {
        return ['revision' => 'integer', 'before_values' => 'array', 'after_values' => 'array'];
    }
}
