<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Database\Factories\ServiceMaterialBalanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

#[Fillable(['maintenance_service_id', 'material_id', 'quantity'])]
class ServiceMaterialBalance extends Model
{
    /** @use HasFactory<ServiceMaterialBalanceFactory> */
    use HasFactory;

    protected $attributes = ['quantity' => '0.000'];

    protected static function booted(): void
    {
        static::saving(function (self $balance): void {
            Validator::make($balance->getAttributes(), [
                'maintenance_service_id' => ['required', 'integer', 'exists:maintenance_services,id'],
                'material_id' => ['required', 'integer', 'exists:materials,id'],
                'quantity' => ['required', 'numeric', 'decimal:0,3'],
            ])->validate();

            $quantity = BigDecimal::of((string) $balance->quantity);

            if ($quantity->compareTo(0) < 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'El saldo de inventario no puede ser negativo.',
                ]);
            }

            if ($quantity->compareTo(BigDecimal::of('99999999999.999')) > 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'El saldo excede la capacidad permitida.',
                ]);
            }

            if ($balance->exists && ($balance->isDirty('maintenance_service_id') || $balance->isDirty('material_id'))) {
                throw ValidationException::withMessages([
                    'service_material_balance' => 'No se puede cambiar el Servicio ni el material de un saldo existente.',
                ]);
            }
        });

        static::deleting(function (): void {
            throw ValidationException::withMessages([
                'service_material_balance' => 'No se pueden eliminar saldos de Servicio; se debe conservar su histórico.',
            ]);
        });
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(MaintenanceService::class, 'maintenance_service_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3'];
    }
}
