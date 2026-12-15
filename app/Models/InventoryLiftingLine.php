<?php

namespace App\Models;

use App\InventoryLiftingStatus;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

#[Fillable(['inventory_lifting_id', 'revision', 'material_id', 'quantity', 'observations'])]
class InventoryLiftingLine extends Model
{
    protected static function booted(): void
    {
        static::saving(function (self $line): void {
            Validator::make($line->getAttributes(), [
                'inventory_lifting_id' => ['required', 'integer', 'exists:inventory_liftings,id'],
                'revision' => ['required', 'integer', 'min:1'],
                'material_id' => ['required', 'integer', 'exists:materials,id'],
                'quantity' => ['required', 'numeric', 'decimal:0,3'],
                'observations' => ['nullable', 'string'],
            ])->validate();

            $lifting = $line->lifting()->firstOrFail();

            if ($lifting->status !== InventoryLiftingStatus::Draft || (int) $line->revision !== $lifting->revision) {
                throw ValidationException::withMessages([
                    'inventory_lifting_line' => 'Sólo se pueden editar líneas de la revisión borrador actual.',
                ]);
            }

            if ($line->exists && ($line->isDirty('inventory_lifting_id') || $line->isDirty('revision') || $line->isDirty('material_id'))) {
                throw ValidationException::withMessages([
                    'inventory_lifting_line' => 'No se puede cambiar la identidad de una línea existente.',
                ]);
            }

            $quantity = BigDecimal::of((string) $line->quantity);

            if ($quantity->compareTo(0) < 0 || $quantity->compareTo(BigDecimal::of('99999999999.999')) > 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'La cantidad debe estar entre 0.000 y 99999999999.999.',
                ]);
            }
        });

        static::deleting(function (self $line): void {
            $lifting = $line->lifting()->firstOrFail();

            if ($lifting->status !== InventoryLiftingStatus::Draft || (int) $line->revision !== $lifting->revision) {
                throw ValidationException::withMessages([
                    'inventory_lifting_line' => 'No se pueden eliminar líneas de una revisión enviada.',
                ]);
            }
        });
    }

    public function lifting(): BelongsTo
    {
        return $this->belongsTo(InventoryLifting::class, 'inventory_lifting_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function initialMovement(): HasOne
    {
        return $this->hasOne(InventoryMovement::class, 'inventory_lifting_line_id');
    }

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'quantity' => 'decimal:3',
        ];
    }
}
