<?php

namespace App\Models;

use App\MaterialType;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

#[Fillable(['maintenance_period_inventory_id', 'material_id', 'material_code_snapshot', 'material_name_snapshot', 'material_type_snapshot', 'unit_name_snapshot', 'unit_symbol_snapshot', 'initial_quantity', 'entries_quantity', 'exits_quantity', 'adjustment_in_quantity', 'adjustment_out_quantity', 'final_quantity'])]
class MaintenancePeriodInventoryLine extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::saving(function (self $line): void {
            if ($line->exists) {
                throw ValidationException::withMessages(['inventory' => 'Las líneas del inventario materializado son inmutables.']);
            }
            $validated = Validator::make($line->getAttributes(), [
                'maintenance_period_inventory_id' => ['required', 'integer', 'exists:maintenance_period_inventories,id'],
                'material_id' => ['required', 'integer', 'exists:materials,id'],
                'material_code_snapshot' => ['required', 'string', 'max:30'],
                'material_name_snapshot' => ['required', 'string', 'max:160'],
                'material_type_snapshot' => ['required', Rule::enum(MaterialType::class)],
                'unit_name_snapshot' => ['required', 'string', 'max:100'],
                'unit_symbol_snapshot' => ['required', 'string', 'max:20'],
                'initial_quantity' => ['required', 'numeric', 'decimal:0,3'],
                'entries_quantity' => ['required', 'numeric', 'decimal:0,3'],
                'exits_quantity' => ['required', 'numeric', 'decimal:0,3'],
                'adjustment_in_quantity' => ['required', 'numeric', 'decimal:0,3'],
                'adjustment_out_quantity' => ['required', 'numeric', 'decimal:0,3'],
                'final_quantity' => ['required', 'numeric', 'decimal:0,3'],
            ])->validate();

            $initial = BigDecimal::of((string) $validated['initial_quantity'])->toScale(3);
            $entries = BigDecimal::of((string) $validated['entries_quantity'])->toScale(3);
            $exits = BigDecimal::of((string) $validated['exits_quantity'])->toScale(3);
            $adjustmentIn = BigDecimal::of((string) $validated['adjustment_in_quantity'])->toScale(3);
            $adjustmentOut = BigDecimal::of((string) $validated['adjustment_out_quantity'])->toScale(3);
            $final = BigDecimal::of((string) $validated['final_quantity'])->toScale(3);
            $maximum = BigDecimal::of('99999999999.999');
            $maximumFlow = BigDecimal::of(str_repeat('9', 62).'.999');
            $expected = $initial->plus($entries)->minus($exits)->plus($adjustmentIn)->minus($adjustmentOut)->toScale(3);

            foreach ([$initial, $entries, $exits, $adjustmentIn, $adjustmentOut, $final] as $amount) {
                if ($amount->compareTo(0) < 0) {
                    throw ValidationException::withMessages(['inventory' => 'Las cantidades del corte no pueden ser negativas.']);
                }
            }
            if ($initial->compareTo($maximum) > 0 || $final->compareTo($maximum) > 0
                || $entries->compareTo($maximumFlow) > 0 || $exits->compareTo($maximumFlow) > 0
                || $adjustmentIn->compareTo($maximumFlow) > 0 || $adjustmentOut->compareTo($maximumFlow) > 0
                || $expected->compareTo($final) !== 0) {
                throw ValidationException::withMessages(['inventory' => 'El saldo final no corresponde a los movimientos o excede DECIMAL(14,3).']);
            }

            $inventory = MaintenancePeriodInventory::query()->with('period')->findOrFail($line->maintenance_period_inventory_id);
            if (! ServiceMaterialBalance::query()->where('maintenance_service_id', $inventory->period->maintenance_service_id)->where('material_id', $line->material_id)->exists()) {
                throw ValidationException::withMessages(['material_id' => 'El Material no tiene una relación de saldo con el Servicio del Periodo.']);
            }
        });

        static::updating(function (): never {
            throw ValidationException::withMessages(['inventory' => 'Las líneas del inventario materializado son inmutables.']);
        });

        static::deleting(function (): never {
            throw ValidationException::withMessages(['inventory' => 'No se pueden eliminar líneas del inventario histórico.']);
        });
    }

    public function inventory(): BelongsTo
    {
        return $this->belongsTo(MaintenancePeriodInventory::class, 'maintenance_period_inventory_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    protected function casts(): array
    {
        return [
            'initial_quantity' => 'decimal:3',
            'entries_quantity' => 'decimal:3',
            'exits_quantity' => 'decimal:3',
            'adjustment_in_quantity' => 'decimal:3',
            'adjustment_out_quantity' => 'decimal:3',
            'final_quantity' => 'decimal:3',
        ];
    }
}
