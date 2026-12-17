<?php

namespace Tests\Feature\Models;

use App\InventoryMovementType;
use App\Models\InventoryLifting;
use App\Models\InventoryLiftingLine;
use App\Models\InventoryMovement;
use App\Models\MaintenanceActivity;
use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\ServiceMaterialBalance;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\DatabaseTestCase;

class InventoryMovementTest extends DatabaseTestCase
{
    public function test_movement_schema_has_audit_references_and_unique_nullable_lifting_line_reference(): void
    {
        $this->assertTrue(Schema::hasColumns('inventory_movements', [
            'id',
            'service_material_balance_id',
            'maintenance_period_id',
            'maintenance_activity_id',
            'inventory_lifting_line_id',
            'type',
            'quantity',
            'balance_before',
            'balance_after',
            'occurred_at',
            'performed_by',
            'reason',
            'created_at',
        ]));
        $this->assertFalse(Schema::hasColumn('inventory_movements', 'updated_at'));
        $this->assertFalse(Schema::hasColumn('inventory_movements', 'source_lifting_line_id'));
        $this->assertFalse(Schema::hasColumn('inventory_movements', 'plant_id'));
        $this->assertFalse(Schema::hasColumn('inventory_movements', 'condition'));
        $this->assertSame('numeric', Schema::getColumnType('inventory_movements', 'quantity'));
        $this->assertContains('im_lifting_line_unique', array_column(Schema::getIndexes('inventory_movements'), 'name'));
    }

    public function test_movement_preserves_type_exact_decimals_and_required_relations(): void
    {
        [$service, $period, $balance, $actor] = $this->context('5.000');
        $activity = MaintenanceActivity::factory()->for($service, 'service')->create();
        $movement = $this->createMovement($balance, $period, $actor, [
            'maintenance_activity_id' => $activity->id,
            'type' => InventoryMovementType::Entry,
            'quantity' => '1.125',
            'balance_before' => '5.000',
            'balance_after' => '6.125',
        ]);

        $movement->refresh();

        $this->assertSame(InventoryMovementType::Entry, $movement->type);
        $this->assertSame('1.125', $movement->quantity);
        $this->assertSame('5.000', $movement->balance_before);
        $this->assertSame('6.125', $movement->balance_after);
        $this->assertSame('2026-12-10 08:30:00', $movement->occurred_at->toDateTimeString());
        $this->assertTrue($movement->balance->is($balance));
        $this->assertTrue($movement->period->is($period));
        $this->assertTrue($movement->activity->is($activity));
        $this->assertTrue($movement->performer->is($actor));
        $this->assertSame([$movement->id], $period->inventoryMovements()->pluck('id')->all());
        $this->assertSame([$movement->id], $activity->inventoryMovements()->pluck('id')->all());
        $this->assertSame([$movement->id], $actor->inventoryMovementsPerformed()->pluck('id')->all());
    }

    public function test_movement_accepts_optional_activity_and_zero_initial_inventory(): void
    {
        [$service, $period, $balance, $actor] = $this->context();
        $line = $this->approvedLiftingLine($service, $balance->material_id, $actor);
        $movement = $this->createMovement($balance, $period, $actor, [
            'inventory_lifting_line_id' => $line->getKey(),
            'type' => InventoryMovementType::Initial,
            'quantity' => '0.000',
            'balance_before' => '0.000',
            'balance_after' => '0.000',
        ]);

        $this->assertNull($movement->maintenance_activity_id);
        $this->assertSame(InventoryMovementType::Initial, $movement->type);
        $this->assertSame('0.000', $movement->quantity);
        $this->assertSame(1, $service->inventoryMovements()->count());
        $this->assertTrue($movement->initialLiftingLine->is($line));
        $this->assertSame(1, $balance->movements()->whereNull('maintenance_activity_id')->count());
        $this->assertDatabaseCount('plant_materials', 0);
    }

    public function test_movement_rejects_negative_or_over_precision_values(): void
    {
        [$service, $period, $balance, $actor] = $this->context();

        $this->expectValidation($this->movement($balance, $period, $actor, [
            'quantity' => '-0.001',
            'balance_before' => '0.000',
            'balance_after' => '0.000',
        ]), 'quantity');
        $this->expectValidation($this->movement($balance, $period, $actor, [
            'quantity' => '1.000',
            'balance_before' => '-0.001',
            'balance_after' => '0.999',
        ]), 'balance_before');
        $this->expectValidation($this->movement($balance, $period, $actor, [
            'quantity' => '1.000',
            'balance_before' => '0.000',
            'balance_after' => '-0.001',
        ]), 'balance_after');
        $this->expectValidation($this->movement($balance, $period, $actor, [
            'quantity' => '1.1234',
            'balance_before' => '0.000',
            'balance_after' => '1.1234',
        ]), 'quantity');
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_movement_rejects_unknown_types_and_inconsistent_balance_effects(): void
    {
        [, $period, $balance, $actor] = $this->context();

        $invalidTypeMovement = $this->movement($balance, $period, $actor);
        $invalidTypeMovement->setRawAttributes(array_replace($invalidTypeMovement->getAttributes(), ['type' => 'recovery']));
        $this->expectValidation($invalidTypeMovement, 'type');
        $this->expectValidation($this->movement($balance, $period, $actor, [
            'type' => InventoryMovementType::Entry,
            'quantity' => '2.000',
            'balance_before' => '1.000',
            'balance_after' => '4.000',
        ]), 'balance_after');
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_adjustment_requires_a_reason_and_each_direction_is_explicit(): void
    {
        [, $period, $balance, $actor] = $this->context('3.000');

        $this->expectValidation($this->movement($balance, $period, $actor, [
            'type' => InventoryMovementType::AdjustmentIn,
            'quantity' => '1.000',
            'balance_before' => '3.000',
            'balance_after' => '4.000',
        ]), 'reason');

        $movement = $this->createMovement($balance, $period, $actor, [
            'type' => InventoryMovementType::AdjustmentOut,
            'quantity' => '1.000',
            'balance_before' => '3.000',
            'balance_after' => '2.000',
            'reason' => 'Corrección autorizada documentada.',
        ]);

        $this->assertSame(InventoryMovementType::AdjustmentOut, $movement->type);
        $this->assertSame('Corrección autorizada documentada.', $movement->reason);
    }

    public function test_exit_subtracts_exact_decimal_quantity_from_balance(): void
    {
        [, $period, $balance, $actor] = $this->context('12.345');

        $movement = $this->createMovement($balance, $period, $actor, [
            'type' => InventoryMovementType::Exit,
            'quantity' => '2.125',
            'balance_before' => '12.345',
            'balance_after' => '10.220',
        ])->fresh();

        $this->assertSame(InventoryMovementType::Exit, $movement->type);
        $this->assertSame('12.345', $movement->balance_before);
        $this->assertSame('2.125', $movement->quantity);
        $this->assertSame('10.220', $movement->balance_after);
        $this->assertSame(0, BigDecimal::of($movement->balance_before)->compareTo(BigDecimal::of('12.345')));
        $this->assertSame(0, BigDecimal::of($movement->quantity)->compareTo(BigDecimal::of('2.125')));
        $this->assertSame(0, BigDecimal::of($movement->balance_after)->compareTo(BigDecimal::of('10.220')));
    }

    public function test_adjustment_in_accepts_exact_decimal_at_decimal_column_limit(): void
    {
        [, $period, $balance, $actor] = $this->context('99999999998.999');

        $movement = $this->createMovement($balance, $period, $actor, [
            'type' => InventoryMovementType::AdjustmentIn,
            'quantity' => '1.000',
            'balance_before' => '99999999998.999',
            'balance_after' => '99999999999.999',
            'reason' => 'Ajuste autorizado documentado.',
        ])->fresh();

        $maximum = BigDecimal::of('99999999999.999');

        $this->assertSame(InventoryMovementType::AdjustmentIn, $movement->type);
        $this->assertSame('99999999998.999', $movement->balance_before);
        $this->assertSame('1.000', $movement->quantity);
        $this->assertSame('99999999999.999', $movement->balance_after);
        $this->assertSame(0, BigDecimal::of($movement->balance_before)->compareTo(BigDecimal::of('99999999998.999')));
        $this->assertSame(0, BigDecimal::of($movement->quantity)->compareTo(BigDecimal::of('1.000')));
        $this->assertSame(0, BigDecimal::of($movement->balance_after)->compareTo($maximum));
        $this->assertLessThanOrEqual(0, BigDecimal::of($movement->balance_after)->compareTo($maximum));
    }

    public function test_movement_rejects_a_period_or_activity_from_another_service(): void
    {
        [$service, , $balance, $actor] = $this->context();
        $otherService = MaintenanceService::factory()->create();
        $otherPeriod = MaintenancePeriod::factory()->for($otherService, 'service')->create();
        $otherActivity = MaintenanceActivity::factory()->for($otherService, 'service')->create();

        $this->expectValidation($this->movement($balance, $otherPeriod, $actor), 'maintenance_period_id');
        $sameServicePeriod = MaintenancePeriod::factory()->for($service, 'service')->create();
        $this->expectValidation($this->movement($balance, $sameServicePeriod, $actor, [
            'maintenance_activity_id' => $otherActivity->id,
        ]), 'maintenance_activity_id');

        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_database_enforces_all_movement_foreign_keys(): void
    {
        [, $period, $balance, $actor] = $this->context();
        $activity = MaintenanceActivity::factory()->for($balance->service, 'service')->create();
        $movement = $this->createMovement($balance, $period, $actor, ['maintenance_activity_id' => $activity->id]);
        $attributes = $movement->getAttributes();
        unset($attributes['id']);

        foreach ([
            'service_material_balance_id',
            'maintenance_period_id',
            'maintenance_activity_id',
            'performed_by',
        ] as $foreignKey) {
            try {
                DB::table('inventory_movements')->insert(array_replace($attributes, [$foreignKey => 999999]));
                $this->fail("The {$foreignKey} foreign key accepted a missing parent.");
            } catch (QueryException $exception) {
                $this->assertSame('23000', $exception->errorInfo[0]);
            }
        }
    }

    public function test_movement_cannot_be_updated_or_deleted_through_eloquent(): void
    {
        [, $period, $balance, $actor] = $this->context();
        $movement = $this->createMovement($balance, $period, $actor);

        try {
            $movement->update(['reason' => 'Cambio silencioso.']);
            $this->fail('A historical movement was updated.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('inventory_movement', $exception->errors());
        }

        try {
            $movement->delete();
            $this->fail('A historical movement was deleted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('inventory_movement', $exception->errors());
        }

        $this->assertModelExists($movement);
        $this->assertNull($movement->fresh()->reason);
    }

    public function test_database_preserves_period_activity_balance_and_actor_referenced_by_movements(): void
    {
        [, $period, $balance, $actor] = $this->context();
        $activity = MaintenanceActivity::factory()->for($balance->service, 'service')->create();
        $movement = $this->createMovement($balance, $period, $actor, ['maintenance_activity_id' => $activity->id]);

        foreach ([
            ['table' => 'maintenance_periods', 'id' => $period->id],
            ['table' => 'maintenance_activities', 'id' => $activity->id],
            ['table' => 'service_material_balances', 'id' => $balance->id],
            ['table' => 'users', 'id' => $actor->id],
        ] as $parent) {
            try {
                DB::table($parent['table'])->where('id', $parent['id'])->delete();
                $this->fail("The {$parent['table']} parent was deleted despite its movement.");
            } catch (QueryException $exception) {
                $this->assertSame('23000', $exception->errorInfo[0]);
            }
        }

        $this->assertModelExists($movement);
        $this->assertDatabaseCount('plant_materials', 0);
    }

    /** @return array{MaintenanceService, MaintenancePeriod, ServiceMaterialBalance, User} */
    private function context(string $balanceQuantity = '0.000'): array
    {
        $service = MaintenanceService::factory()->create();
        $period = MaintenancePeriod::factory()->for($service, 'service')->create();
        $balance = ServiceMaterialBalance::factory()->for($service, 'service')->create(['quantity' => $balanceQuantity]);

        return [$service, $period, $balance, User::factory()->create()];
    }

    /** @param array<string, mixed> $attributes */
    private function createMovement(ServiceMaterialBalance $balance, MaintenancePeriod $period, User $actor, array $attributes = []): InventoryMovement
    {
        return InventoryMovement::create(array_replace([
            'service_material_balance_id' => $balance->id,
            'maintenance_period_id' => $period->id,
            'type' => InventoryMovementType::Entry,
            'quantity' => '1.000',
            'balance_before' => '0.000',
            'balance_after' => '1.000',
            'occurred_at' => '2026-12-10 08:30:00',
            'performed_by' => $actor->id,
        ], $attributes));
    }

    /** @param array<string, mixed> $attributes */
    private function movement(ServiceMaterialBalance $balance, MaintenancePeriod $period, User $actor, array $attributes = []): InventoryMovement
    {
        return new InventoryMovement(array_replace([
            'service_material_balance_id' => $balance->id,
            'maintenance_period_id' => $period->id,
            'type' => InventoryMovementType::Entry,
            'quantity' => '1.000',
            'balance_before' => '0.000',
            'balance_after' => '1.000',
            'occurred_at' => '2026-12-10 08:30:00',
            'performed_by' => $actor->id,
        ], $attributes));
    }

    private function expectValidation(InventoryMovement $movement, string $field): void
    {
        try {
            $movement->save();
            $this->fail('An invalid inventory movement was saved.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }

    private function approvedLiftingLine(MaintenanceService $service, int $materialId, User $actor): InventoryLiftingLine
    {
        $lifting = InventoryLifting::factory()->for($service, 'service')->create(['created_by' => $actor->getKey()]);
        $line = InventoryLiftingLine::query()->create([
            'inventory_lifting_id' => $lifting->getKey(),
            'revision' => 1,
            'material_id' => $materialId,
            'quantity' => '0.000',
        ]);
        DB::table('inventory_liftings')->where('id', $lifting->getKey())->update(['status' => 'approved']);

        return $line;
    }
}
