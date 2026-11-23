<?php

namespace App\Models;

use App\MaintenanceWorkProgramStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

#[Fillable(['maintenance_service_id', 'status', 'revision', 'activated_by', 'activated_at', 'completed_by', 'completed_at'])]
class MaintenanceWorkProgram extends Model
{
    protected $attributes = ['status' => 'draft', 'revision' => 0];

    protected static function booted(): void
    {
        static::deleting(function (): void {
            throw ValidationException::withMessages(['program' => 'No se pueden eliminar programas de trabajo.']);
        });
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(MaintenanceService::class, 'maintenance_service_id');
    }

    public function activator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(MaintenanceWorkProgramEvent::class)->orderBy('id');
    }

    protected function casts(): array
    {
        return [
            'status' => MaintenanceWorkProgramStatus::class,
            'revision' => 'integer',
            'activated_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }
}
