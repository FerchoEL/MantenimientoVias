<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

#[Fillable(['maintenance_period_id', 'materialized_at', 'materialized_by'])]
class MaintenancePeriodInventory extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::saving(function (self $inventory): void {
            if ($inventory->exists) {
                throw ValidationException::withMessages(['inventory' => 'El inventario materializado del Periodo es inmutable.']);
            }
            Validator::make($inventory->getAttributes(), [
                'maintenance_period_id' => ['required', 'integer', 'exists:maintenance_periods,id', 'unique:maintenance_period_inventories,maintenance_period_id'],
                'materialized_at' => ['required', 'date'],
                'materialized_by' => ['required', 'integer', 'exists:users,id'],
            ])->validate();
        });

        static::updating(function (): never {
            throw ValidationException::withMessages(['inventory' => 'El inventario materializado del Periodo es inmutable.']);
        });

        static::deleting(function (): never {
            throw ValidationException::withMessages(['inventory' => 'No se puede eliminar el inventario histórico del Periodo.']);
        });
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(MaintenancePeriod::class, 'maintenance_period_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(MaintenancePeriodInventoryLine::class);
    }

    protected function casts(): array
    {
        return ['materialized_at' => 'datetime'];
    }
}
