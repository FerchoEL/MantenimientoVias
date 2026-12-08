<?php

namespace Tests\Feature;

use App\MaterialType;
use App\Models\Material;
use App\Models\Plant;
use App\Models\PlantMaterial;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Tests\DatabaseTestCase;

class PlantMaterialTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_an_active_material_can_be_enabled_for_each_plant_independently(): void
    {
        $administrator = User::factory()->create()->assignRole('Administrador');
        $firstPlant = Plant::factory()->create();
        $secondPlant = Plant::factory()->create();
        $new = Material::factory()->create(['type' => MaterialType::Nuevo]);
        $recobro = Material::factory()->create(['type' => MaterialType::Recobro]);

        $firstNew = PlantMaterial::enable($administrator, $firstPlant, $new);
        $firstRecobro = PlantMaterial::enable($administrator, $firstPlant, $recobro);
        $secondNew = PlantMaterial::enable($administrator, $secondPlant, $new);

        $this->assertTrue($firstNew->is_enabled);
        $this->assertTrue($firstNew->plant->is($firstPlant));
        $this->assertTrue($firstNew->material->is($new));
        $this->assertIsBool($firstNew->is_enabled);
        $this->assertSame($firstPlant->id, $firstRecobro->plant_id);
        $this->assertSame($recobro->id, $firstRecobro->material_id);
        $this->assertSame($secondPlant->id, $secondNew->plant_id);
        $this->assertCount(2, $firstPlant->plantMaterials);
        $this->assertCount(2, $new->plantMaterials);

        PlantMaterial::disable($administrator, $firstNew);

        $this->assertFalse($firstNew->fresh()->is_enabled);
        $this->assertTrue($firstRecobro->fresh()->is_enabled);
        $this->assertDatabaseCount('plant_materials', 3);
    }

    public function test_the_database_unique_constraint_rejects_a_duplicate_plant_material_pair(): void
    {
        $plant = Plant::factory()->create();
        $material = Material::factory()->create();

        DB::table('plant_materials')->insert([
            'plant_id' => $plant->id,
            'material_id' => $material->id,
            'is_enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectException(QueryException::class);

        DB::table('plant_materials')->insert([
            'plant_id' => $plant->id,
            'material_id' => $material->id,
            'is_enabled' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_disabling_and_reenabling_preserves_the_same_association_identity(): void
    {
        $administrator = User::factory()->create()->assignRole('Administrador');
        $plant = Plant::factory()->create();
        $material = Material::factory()->create();
        $plantMaterial = PlantMaterial::enable($administrator, $plant, $material);

        $disabled = PlantMaterial::disable($administrator, $plantMaterial);
        $reenabled = PlantMaterial::enable($administrator, $plant, $material);
        $repeatedEnable = PlantMaterial::enable($administrator, $plant, $material);

        $this->assertFalse($disabled->is_enabled);
        $this->assertTrue($reenabled->is_enabled);
        $this->assertSame($plantMaterial->id, $reenabled->id);
        $this->assertSame($plantMaterial->id, $repeatedEnable->id);
        $this->assertDatabaseCount('plant_materials', 1);
    }

    public function test_disable_is_idempotent_and_does_not_change_the_global_material(): void
    {
        $administrator = User::factory()->create()->assignRole('Administrador');
        $plant = Plant::factory()->create();
        $material = Material::factory()->create();
        $plantMaterial = PlantMaterial::enable($administrator, $plant, $material);

        PlantMaterial::disable($administrator, $plantMaterial);
        PlantMaterial::disable($administrator, $plantMaterial);

        $this->assertFalse($plantMaterial->fresh()->is_enabled);
        $this->assertTrue($material->fresh()->is_active);
        $this->assertSame($material->id, $plantMaterial->fresh()->material_id);
    }

    public function test_availability_requires_an_enabled_local_association_and_an_active_global_material(): void
    {
        $administrator = User::factory()->create()->assignRole('Administrador');
        $plant = Plant::factory()->create();
        $otherPlant = Plant::factory()->create();
        $available = Material::factory()->create();
        $disabledLocally = Material::factory()->create();
        $disabledGlobally = Material::factory()->create();

        $availableAssociation = PlantMaterial::enable($administrator, $plant, $available);
        $disabledAssociation = PlantMaterial::enable($administrator, $plant, $disabledLocally);
        PlantMaterial::disable($administrator, $disabledAssociation);
        $globallyDisabledAssociation = PlantMaterial::enable($administrator, $plant, $disabledGlobally);
        $disabledGlobally->update(['is_active' => false]);
        PlantMaterial::enable($administrator, $otherPlant, $available);

        $this->assertSame([$availableAssociation->id], PlantMaterial::query()
            ->availableFor($plant)
            ->pluck('id')
            ->all());
        $this->assertTrue($globallyDisabledAssociation->fresh()->is_enabled);
        $this->assertFalse(PlantMaterial::query()->availableFor($plant)->whereKey($globallyDisabledAssociation)->exists());

        $disabledGlobally->update(['is_active' => true]);

        $this->assertTrue(PlantMaterial::query()->availableFor($plant)->whereKey($globallyDisabledAssociation)->exists());
        $this->assertTrue($globallyDisabledAssociation->fresh()->is_enabled);
    }

    public function test_inactive_materials_cannot_be_enabled_but_existing_local_state_is_not_changed(): void
    {
        $administrator = User::factory()->create()->assignRole('Administrador');
        $plant = Plant::factory()->create();
        $material = Material::factory()->create();
        $plantMaterial = PlantMaterial::enable($administrator, $plant, $material);
        $material->update(['is_active' => false]);

        try {
            PlantMaterial::enable($administrator, $plant, $material);
            $this->fail('An inactive material was enabled.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('material_id', $exception->errors());
        }

        $this->assertTrue($plantMaterial->fresh()->is_enabled);
        $this->assertSame($plantMaterial->id, PlantMaterial::query()->where('plant_id', $plant->id)->value('id'));
    }

    public function test_association_identity_cannot_be_reassigned_or_physically_deleted(): void
    {
        $plantMaterial = PlantMaterial::factory()->create();

        $plantMaterial->plant_id = Plant::factory()->create()->id;

        try {
            $plantMaterial->save();
            $this->fail('The plant of an existing association was changed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('plant_material', $exception->errors());
        }

        try {
            $plantMaterial->fresh()->delete();
            $this->fail('An association was physically deleted through Eloquent.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('plant_material', $exception->errors());
        }

        $persistedPlantMaterial = $plantMaterial->fresh();

        $this->assertModelExists($persistedPlantMaterial);

        foreach ([
            ['table' => 'plants', 'id' => $persistedPlantMaterial->plant_id],
            ['table' => 'materials', 'id' => $persistedPlantMaterial->material_id],
        ] as $reference) {
            try {
                DB::table($reference['table'])->where('id', $reference['id'])->delete();
                $this->fail("The referenced {$reference['table']} record was deleted.");
            } catch (QueryException) {
                $this->assertDatabaseHas('plant_materials', ['id' => $persistedPlantMaterial->id]);
            }
        }
    }

    public function test_manage_materials_reuses_the_existing_permission_and_plant_scope(): void
    {
        $administrator = User::factory()->create()->assignRole('Administrador');
        $manager = User::factory()->create()->assignRole('Jefe de supervisores');
        $supervisor = User::factory()->create()->assignRole('Supervisor');
        $plant = Plant::factory()->create();
        $material = Material::factory()->create();

        $this->assertTrue(Gate::forUser($administrator)->allows('manageMaterials', $plant));
        $this->assertTrue(Gate::forUser($manager)->allows('manageMaterials', $plant));
        $this->assertFalse(Gate::forUser($supervisor)->allows('manageMaterials', $plant));

        $association = PlantMaterial::enable($manager, $plant, $material);

        $this->expectException(AuthorizationException::class);
        PlantMaterial::disable($supervisor, $association);
    }

    public function test_invalid_foreign_keys_and_inactive_materials_are_rejected_by_the_model(): void
    {
        foreach ([
            ['plant_id' => null],
            ['plant_id' => 999999],
            ['material_id' => null],
            ['material_id' => 999999],
        ] as $attributes) {
            try {
                PlantMaterial::factory()->make($attributes)->save();
                $this->fail('An association with invalid foreign keys was saved.');
            } catch (ValidationException $exception) {
                $this->assertNotEmpty($exception->errors());
            }
        }

        $inactiveMaterial = Material::factory()->create(['is_active' => false]);

        $this->expectException(ValidationException::class);
        PlantMaterial::factory()->create(['material_id' => $inactiveMaterial->id]);
    }
}
