<?php

namespace Tests\Feature\Models;

use App\MaterialType;
use App\Models\MaintenanceService;
use App\Models\Material;
use App\Models\Plant;
use App\Models\ServiceMaterialBalance;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\DatabaseTestCase;

class ServiceMaterialBalanceTest extends DatabaseTestCase
{
    public function test_balance_schema_includes_the_optional_service_material_minimum(): void
    {
        $this->assertTrue(Schema::hasColumns('service_material_balances', [
            'id',
            'maintenance_service_id',
            'material_id',
            'quantity',
            'minimum_quantity',
            'created_at',
            'updated_at',
        ]));
        $this->assertFalse(Schema::hasColumn('service_material_balances', 'plant_id'));
        $this->assertFalse(Schema::hasColumn('service_material_balances', 'condition'));
        $this->assertFalse(Schema::hasColumn('service_material_balances', 'unit_id'));
        $this->assertSame('numeric', Schema::getColumnType('service_material_balances', 'quantity'));
        $this->assertSame('numeric', Schema::getColumnType('service_material_balances', 'minimum_quantity'));
        $columns = collect(Schema::getColumns('service_material_balances'))->keyBy('name');
        $this->assertTrue($columns->get('minimum_quantity')['nullable']);
    }

    public function test_balance_keeps_service_and_new_or_recovery_materials_independent(): void
    {
        $plant = Plant::factory()->create();
        $firstService = MaintenanceService::factory()->for($plant)->create();
        $secondService = MaintenanceService::factory()->for($plant)->create();
        $newMaterial = Material::factory()->create(['type' => MaterialType::Nuevo]);
        $recoveryMaterial = Material::factory()->create(['type' => MaterialType::Recobro]);

        $firstServiceNew = ServiceMaterialBalance::factory()->for($firstService, 'service')->for($newMaterial)->create(['quantity' => '12.345']);
        $firstServiceRecovery = ServiceMaterialBalance::factory()->for($firstService, 'service')->for($recoveryMaterial)->create(['quantity' => '2.125']);
        $secondServiceNew = ServiceMaterialBalance::factory()->for($secondService, 'service')->for($newMaterial)->create(['quantity' => '7.500']);
        $secondServiceRecovery = ServiceMaterialBalance::factory()->for($secondService, 'service')->for($recoveryMaterial)->create(['quantity' => '0.000']);

        $this->assertSame('12.345', $firstServiceNew->refresh()->quantity);
        $this->assertSame('2.125', $firstServiceRecovery->refresh()->quantity);
        $this->assertSame('7.500', $secondServiceNew->refresh()->quantity);
        $this->assertSame('0.000', $secondServiceRecovery->refresh()->quantity);
        $this->assertTrue($firstServiceNew->service->is($firstService));
        $this->assertTrue($firstServiceNew->material->is($newMaterial));
        $this->assertSame(4, ServiceMaterialBalance::query()->count());
        $this->assertDatabaseCount('plant_materials', 0);
    }

    public function test_balance_defaults_to_exact_zero_and_rejects_negative_quantity(): void
    {
        $balance = ServiceMaterialBalance::factory()->create();

        $this->assertSame('0.000', $balance->refresh()->quantity);

        $balance->quantity = '-0.001';

        try {
            $balance->save();
            $this->fail('A negative service material balance was saved.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $this->assertSame('0.000', $balance->fresh()->quantity);
    }

    public function test_optional_minimum_reports_only_balances_strictly_below_the_threshold(): void
    {
        $withoutMinimum = ServiceMaterialBalance::factory()->create(['quantity' => '4.000']);
        $belowMinimum = ServiceMaterialBalance::factory()->create(['quantity' => '4.999', 'minimum_quantity' => '5.000']);
        $equalToMinimum = ServiceMaterialBalance::factory()->create(['quantity' => '5.000', 'minimum_quantity' => '5.000']);
        $aboveMinimum = ServiceMaterialBalance::factory()->create(['quantity' => '5.001', 'minimum_quantity' => '5.000']);

        $this->assertNull($withoutMinimum->minimum_quantity);
        $this->assertNull($withoutMinimum->inventoryWarning());
        $this->assertTrue($belowMinimum->isBelowMinimum());
        $this->assertSame('Existencia por debajo del mínimo de 5.000.', $belowMinimum->inventoryWarning());
        $this->assertFalse($equalToMinimum->isBelowMinimum());
        $this->assertNull($equalToMinimum->inventoryWarning());
        $this->assertFalse($aboveMinimum->isBelowMinimum());
        $this->assertNull($aboveMinimum->inventoryWarning());
    }

    public function test_zero_balance_is_reported_with_or_without_a_minimum(): void
    {
        $withoutMinimum = ServiceMaterialBalance::factory()->create(['quantity' => '0.000']);
        $belowMinimum = ServiceMaterialBalance::factory()->create(['quantity' => '0.000', 'minimum_quantity' => '1.000']);

        $this->assertSame('Existencia en cero.', $withoutMinimum->inventoryWarning());
        $this->assertSame('Existencia en cero; por debajo del mínimo de 1.000.', $belowMinimum->inventoryWarning());
    }

    public function test_minimum_accepts_exact_decimal_values_and_rejects_invalid_values(): void
    {
        $balance = ServiceMaterialBalance::factory()->create(['minimum_quantity' => '1.125']);

        $this->assertSame('1.125', $balance->refresh()->minimum_quantity);

        foreach (['-0.001', '1.0001', '100000000000.000'] as $minimum) {
            $balance->minimum_quantity = $minimum;

            try {
                $balance->save();
                $this->fail("The minimum {$minimum} should have been rejected.");
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('minimum_quantity', $exception->errors());
            }

            $this->assertSame('1.125', $balance->fresh()->minimum_quantity);
        }

        $balance->minimum_quantity = null;
        $balance->save();

        $this->assertNull($balance->fresh()->minimum_quantity);
    }

    public function test_minimum_is_independent_between_services_sharing_a_material(): void
    {
        $material = Material::factory()->create();
        $firstService = MaintenanceService::factory()->create();
        $secondService = MaintenanceService::factory()->create();
        $firstBalance = ServiceMaterialBalance::factory()->for($firstService, 'service')->for($material)->create([
            'quantity' => '3.000',
            'minimum_quantity' => '4.000',
        ]);
        $secondBalance = ServiceMaterialBalance::factory()->for($secondService, 'service')->for($material)->create([
            'quantity' => '3.000',
        ]);

        $this->assertSame('4.000', $firstBalance->minimum_quantity);
        $this->assertTrue($firstBalance->isBelowMinimum());
        $this->assertNull($secondBalance->minimum_quantity);
        $this->assertNull($secondBalance->inventoryWarning());
    }

    public function test_balance_rejects_duplicate_service_material_pairs(): void
    {
        $balance = ServiceMaterialBalance::factory()->create();

        try {
            ServiceMaterialBalance::factory()
                ->for($balance->service, 'service')
                ->for($balance->material)
                ->create();
            $this->fail('A duplicate service/material balance was saved.');
        } catch (QueryException) {
            $this->assertDatabaseCount('service_material_balances', 1);
        }
    }

    public function test_database_foreign_keys_reject_missing_service_or_material(): void
    {
        $attributes = ServiceMaterialBalance::factory()->make()->getAttributes();
        unset($attributes['created_at'], $attributes['updated_at']);

        foreach (['maintenance_service_id', 'material_id'] as $foreignKey) {
            $invalidAttributes = array_replace($attributes, [$foreignKey => 999999]);

            try {
                DB::table('service_material_balances')->insert($invalidAttributes);
                $this->fail("The {$foreignKey} foreign key accepted a missing parent.");
            } catch (QueryException $exception) {
                $this->assertSame('23000', $exception->errorInfo[0]);
            }
        }

        $this->assertDatabaseCount('service_material_balances', 0);
    }

    public function test_database_preserves_service_and_material_referenced_by_balance(): void
    {
        $balance = ServiceMaterialBalance::factory()->create();

        foreach ([
            ['table' => 'maintenance_services', 'id' => $balance->maintenance_service_id],
            ['table' => 'materials', 'id' => $balance->material_id],
        ] as $parent) {
            try {
                DB::table($parent['table'])->where('id', $parent['id'])->delete();
                $this->fail("The {$parent['table']} parent was deleted despite its balance.");
            } catch (QueryException $exception) {
                $this->assertSame('23000', $exception->errorInfo[0]);
            }
        }

        $this->assertModelExists($balance);
    }
}
