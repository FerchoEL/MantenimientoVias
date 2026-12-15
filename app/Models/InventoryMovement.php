<?php

namespace App\Models;

use App\InventoryLiftingStatus;
use App\InventoryMovementType;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

#[Fillable(['service_material_balance_id', 'maintenance_period_id', 'maintenance_activity_id', 'inventory_lifting_line_id', 'type', 'quantity', 'balance_before', 'balance_after', 'occurred_at', 'performed_by', 'reason'])]
class InventoryMovement extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::saving(function (self $movement): void {
            if ($movement->exists) {
                throw ValidationException::withMessages([
                    'inventory_movement' => 'Los movimientos de inventario son inmutables; registre una corrección compensatoria.',
                ]);
            }

            $validated = Validator::make($movement->getAttributes(), [
                'service_material_balance_id' => ['required', 'integer', 'exists:service_material_balances,id'],
                'maintenance_period_id' => ['required', 'integer', 'exists:maintenance_periods,id'],
                'maintenance_activity_id' => ['nullable', 'integer', 'exists:maintenance_activities,id'],
                'inventory_lifting_line_id' => ['nullable', 'integer', 'exists:inventory_lifting_lines,id'],
                'type' => ['required', Rule::enum(InventoryMovementType::class)],
                'quantity' => ['required', 'numeric', 'decimal:0,3'],
                'balance_before' => ['required', 'numeric', 'decimal:0,3'],
                'balance_after' => ['required', 'numeric', 'decimal:0,3'],
                'occurred_at' => ['required', 'date'],
                'performed_by' => ['required', 'integer', 'exists:users,id'],
                'reason' => ['nullable', 'string'],
            ], [
                'type.enum' => 'El tipo de movimiento no es válido.',
                'quantity.decimal' => 'La cantidad admite hasta tres decimales.',
                'balance_before.decimal' => 'El saldo anterior admite hasta tres decimales.',
                'balance_after.decimal' => 'El saldo posterior admite hasta tres decimales.',
            ])->validate();

            $movement->assertAmountsAreNonNegativeAndInRange($validated);
            $movement->assertReasonForAdjustments($validated);
            $movement->assertConsistentServiceReferences();
            $movement->assertBalanceEffect($validated);
            $movement->assertLiftingLineReference($validated);
        });

        static::deleting(function (): void {
            throw ValidationException::withMessages([
                'inventory_movement' => 'No se pueden eliminar movimientos de inventario; se debe conservar su histórico.',
            ]);
        });
    }

    private function assertAmountsAreNonNegativeAndInRange(array $validated): void
    {
        $maximum = BigDecimal::of('99999999999.999');

        foreach (['quantity', 'balance_before', 'balance_after'] as $attribute) {
            $amount = BigDecimal::of((string) $validated[$attribute]);

            if ($amount->compareTo(0) < 0) {
                throw ValidationException::withMessages([
                    $attribute => 'Las cantidades y saldos de inventario no pueden ser negativos.',
                ]);
            }

            if ($amount->compareTo($maximum) > 0) {
                throw ValidationException::withMessages([
                    $attribute => 'El valor excede la capacidad permitida.',
                ]);
            }
        }
    }

    private function assertReasonForAdjustments(array $validated): void
    {
        if (in_array($validated['type'], [InventoryMovementType::AdjustmentIn->value, InventoryMovementType::AdjustmentOut->value], true)
            && blank($validated['reason'] ?? null)) {
            throw ValidationException::withMessages([
                'reason' => 'El motivo es obligatorio para los ajustes de inventario.',
            ]);
        }
    }

    private function assertConsistentServiceReferences(): void
    {
        $balance = $this->balance()->firstOrFail();
        $period = $this->period()->firstOrFail();

        if ((int) $balance->maintenance_service_id !== (int) $period->maintenance_service_id) {
            throw ValidationException::withMessages([
                'maintenance_period_id' => 'El Periodo debe pertenecer al mismo Servicio que el saldo.',
            ]);
        }

        $activity = $this->activity()->first();

        if ($activity !== null && (int) $balance->maintenance_service_id !== (int) $activity->maintenance_service_id) {
            throw ValidationException::withMessages([
                'maintenance_activity_id' => 'La actividad debe pertenecer al mismo Servicio que el saldo.',
            ]);
        }
    }

    private function assertBalanceEffect(array $validated): void
    {
        $quantity = BigDecimal::of((string) $validated['quantity']);
        $before = BigDecimal::of((string) $validated['balance_before']);
        $after = BigDecimal::of((string) $validated['balance_after']);
        $type = InventoryMovementType::from($validated['type']);

        $expectedAfter = match ($type) {
            InventoryMovementType::Initial => $quantity,
            InventoryMovementType::Entry,
            InventoryMovementType::AdjustmentIn => $before->plus($quantity),
            InventoryMovementType::Exit,
            InventoryMovementType::AdjustmentOut => $before->minus($quantity),
        };

        if ($type === InventoryMovementType::Initial && $before->compareTo(0) !== 0) {
            throw ValidationException::withMessages([
                'balance_before' => 'El saldo anterior del inventario inicial debe ser cero.',
            ]);
        }

        if ($after->compareTo($expectedAfter) !== 0) {
            throw ValidationException::withMessages([
                'balance_after' => 'El saldo posterior no corresponde al tipo y magnitud del movimiento.',
            ]);
        }
    }

    private function assertLiftingLineReference(array $validated): void
    {
        $type = InventoryMovementType::from($validated['type']);
        $liftingLineId = $validated['inventory_lifting_line_id'] ?? null;

        if ($type === InventoryMovementType::Initial && $liftingLineId === null) {
            throw ValidationException::withMessages([
                'inventory_lifting_line_id' => 'El inventario inicial debe vincularse a una línea aprobada.',
            ]);
        }

        if ($type !== InventoryMovementType::Initial && $liftingLineId !== null) {
            throw ValidationException::withMessages([
                'inventory_lifting_line_id' => 'Sólo un movimiento inicial puede vincularse a una línea de levantamiento.',
            ]);
        }

        if ($liftingLineId === null) {
            return;
        }

        $line = $this->initialLiftingLine()->with('lifting')->firstOrFail();
        $balance = $this->balance()->firstOrFail();
        $lifting = $line->lifting;

        if ($lifting->status !== InventoryLiftingStatus::Approved
            || (int) $line->revision !== (int) $lifting->revision
            || (int) $line->material_id !== (int) $balance->material_id
            || (int) $lifting->maintenance_service_id !== (int) $balance->maintenance_service_id
            || BigDecimal::of((string) $line->quantity)->compareTo((string) $validated['quantity']) !== 0
            || filled($validated['maintenance_activity_id'] ?? null)) {
            throw ValidationException::withMessages([
                'inventory_lifting_line_id' => 'La línea debe pertenecer a la revisión aprobada vigente y al mismo Servicio y material.',
            ]);
        }
    }

    public function balance(): BelongsTo
    {
        return $this->belongsTo(ServiceMaterialBalance::class, 'service_material_balance_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(MaintenancePeriod::class, 'maintenance_period_id');
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(MaintenanceActivity::class, 'maintenance_activity_id');
    }

    public function initialLiftingLine(): BelongsTo
    {
        return $this->belongsTo(InventoryLiftingLine::class, 'inventory_lifting_line_id');
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    protected function casts(): array
    {
        return [
            'type' => InventoryMovementType::class,
            'quantity' => 'decimal:3',
            'balance_before' => 'decimal:3',
            'balance_after' => 'decimal:3',
            'occurred_at' => 'datetime',
        ];
    }
}
