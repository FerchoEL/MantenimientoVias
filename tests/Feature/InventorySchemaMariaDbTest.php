<?php

namespace Tests\Feature;

use App\InventoryMovementType;
use App\Models\InventoryMovement;
use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\Material;
use App\Models\ServiceMaterialBalance;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\MariaDbTestCase;

class InventorySchemaMariaDbTest extends MariaDbTestCase
{
    public function test_mariadb_indexes_support_foreign_keys_without_redundant_single_column_indexes(): void
    {
        $this->assertSame(
            ['id', 'maintenance_service_id,material_id', 'material_id'],
            $this->indexColumnSets('service_material_balances'),
        );
        $this->assertSame(
            ['id', 'maintenance_activity_id', 'maintenance_period_id,occurred_at,id', 'performed_by', 'service_material_balance_id,occurred_at,id'],
            $this->indexColumnSets('inventory_movements'),
        );
    }

    public function test_mariadb_decimal_columns_preserve_three_places_and_reject_negative_storage(): void
    {
        foreach ([
            'service_material_balances' => ['quantity'],
            'inventory_movements' => ['quantity', 'balance_before', 'balance_after'],
        ] as $table => $columns) {
            foreach ($columns as $column) {
                $definition = DB::selectOne(
                    'SELECT COLUMN_TYPE AS type FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                    [$table, $column],
                );

                $this->assertSame('decimal(14,3) unsigned', strtolower($definition->type));
            }
        }

        $service = MaintenanceService::factory()->create();
        $material = Material::factory()->create();
        $balance = ServiceMaterialBalance::factory()->for($service, 'service')->for($material)->create(['quantity' => '2.125']);
        $period = MaintenancePeriod::factory()->for($service, 'service')->create();
        $actor = User::factory()->create();
        $movement = InventoryMovement::create([
            'service_material_balance_id' => $balance->id,
            'maintenance_period_id' => $period->id,
            'type' => InventoryMovementType::Entry,
            'quantity' => '0.125',
            'balance_before' => '2.125',
            'balance_after' => '2.250',
            'occurred_at' => '2026-12-10 08:30:00',
            'performed_by' => $actor->id,
        ]);

        $this->assertSame('2.125', $balance->fresh()->quantity);
        $this->assertSame('0.125', $movement->fresh()->quantity);

        try {
            DB::table('service_material_balances')->where('id', $balance->id)->update(['quantity' => '-0.001']);
            $this->fail('MariaDB stored a negative service material balance.');
        } catch (QueryException) {
            $this->assertSame('2.125', $balance->fresh()->quantity);
        }

        foreach (['quantity', 'balance_before', 'balance_after'] as $column) {
            $expected = $movement->{$column};

            try {
                DB::table('inventory_movements')->where('id', $movement->id)->update([$column => '-0.001']);
                $this->fail("MariaDB stored a negative inventory movement {$column}.");
            } catch (QueryException) {
                $this->assertSame($expected, $movement->fresh()->{$column});
            }
        }
    }

    /** @return list<string> */
    private function indexColumnSets(string $table): array
    {
        $indexes = DB::select(
            "SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS index_columns "
            .'FROM information_schema.STATISTICS '
            .'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? '
            .'GROUP BY INDEX_NAME',
            [$table],
        );

        return collect($indexes)->pluck('index_columns')->sort()->values()->all();
    }
}
