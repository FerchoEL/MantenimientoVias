<?php

namespace Tests\Feature;

use App\Filament\Resources\Materials\MaterialResource;
use App\Filament\Resources\Materials\Pages\CreateMaterial;
use App\Filament\Resources\Materials\Pages\EditMaterial;
use App\Filament\Resources\Materials\Pages\ListMaterials;
use App\MaterialType;
use App\Models\MaintenanceUnit;
use App\Models\Material;
use App\Models\MaterialGroup;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\DatabaseTestCase;

class MaterialCatalogTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_material_creation_normalizes_the_code_and_keeps_new_and_recobro_as_independent_materials(): void
    {
        $unit = MaintenanceUnit::factory()->create(['name' => 'Pieza', 'symbol' => 'pza']);

        $group = MaterialGroup::factory()->create(['name' => 'Durmientes']);

        $new = Material::factory()->create([
            'code' => ' kp001 ',
            'name' => 'Durmiente de madera de pino 7x8x8',
            'material_group_id' => $group->id,
            'type' => MaterialType::Nuevo,
            'unit_id' => $unit->id,
        ]);
        $recobro = Material::factory()->create([
            'code' => 'kp018',
            'name' => 'Durmiente de madera de pino 7x8x8',
            'material_group_id' => $group->id,
            'type' => MaterialType::Recobro,
            'unit_id' => $unit->id,
        ]);

        $this->assertSame('KP001', $new->fresh()->code);
        $this->assertSame('Durmiente de madera de pino 7x8x8', $recobro->name);
        $this->assertSame(MaterialType::Nuevo, $new->fresh()->type);
        $this->assertSame(MaterialType::Recobro, $recobro->fresh()->type);
        $this->assertTrue($new->unit->is($unit));
        $this->assertTrue($new->materialGroup->is($group));
    }

    public function test_material_code_is_unique_and_cannot_be_changed_after_creation(): void
    {
        $material = Material::factory()->create(['code' => 'KP072']);

        try {
            Material::factory()->create(['code' => ' kp072 ']);
            $this->fail('A duplicate normalized code was created.');
        } catch (QueryException) {
            $this->assertDatabaseCount('materials', 1);
        }

        $material->code = 'KP073';

        $this->expectException(ValidationException::class);
        $material->save();
    }

    public function test_material_requires_a_valid_active_unit_and_material_group(): void
    {
        $inactiveUnit = MaintenanceUnit::factory()->create(['active' => false]);

        foreach ([
            ['unit_id' => null],
            ['unit_id' => 999999],
            ['unit_id' => $inactiveUnit->id],
            ['material_group_id' => null],
            ['material_group_id' => 999999],
            ['type' => 'X'],
            ['name' => ''],
        ] as $attributes) {
            try {
                Material::factory()->make($attributes)->save();
                $this->fail('An invalid material was saved.');
            } catch (ValidationException|\ValueError $exception) {
                if ($exception instanceof ValidationException) {
                    $this->assertNotEmpty($exception->errors());
                } else {
                    $this->assertNotEmpty($exception->getMessage());
                }
            }
        }
    }

    public function test_material_deactivation_preserves_the_record_and_unit_foreign_key_is_restrictive(): void
    {
        $unit = MaintenanceUnit::factory()->create();
        $material = Material::factory()->create(['unit_id' => $unit->id]);

        $material->update(['is_active' => false]);

        $this->assertModelExists($material);
        $this->assertFalse($material->fresh()->is_active);
        $this->assertDatabaseHas('materials', ['id' => $material->id, 'unit_id' => $unit->id]);

        $this->expectException(QueryException::class);
        DB::table('maintenance_units')->where('id', $unit->id)->delete();
    }

    public function test_inactive_groups_cannot_be_assigned_but_can_be_preserved_while_editing_an_existing_material(): void
    {
        $activeGroup = MaterialGroup::factory()->create(['is_active' => true]);
        $inactiveGroup = MaterialGroup::factory()->create(['is_active' => false]);
        $material = Material::factory()->create(['material_group_id' => $activeGroup->id]);

        try {
            Material::factory()->create(['material_group_id' => $inactiveGroup->id]);
            $this->fail('A material was assigned to an inactive group.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('material_group_id', $exception->errors());
        }

        $activeGroup->update(['is_active' => false]);
        $material->update(['name' => 'Material histórico actualizado']);

        $this->assertSame($activeGroup->id, $material->fresh()->material_group_id);

        $material->material_group_id = $inactiveGroup->id;

        $this->expectException(ValidationException::class);
        $material->save();
    }

    public function test_material_rejects_physical_deletion(): void
    {
        $material = Material::factory()->create();

        try {
            $material->delete();
            $this->fail('A historical material was deleted.');
        } catch (ValidationException $exception) {
            $this->assertNotEmpty($exception->errors());
        }

        $this->assertModelExists($material);
    }

    public function test_administrator_can_create_with_pieza_as_default_and_manage_the_material_through_filament(): void
    {
        $administrator = User::factory()->create()->assignRole('Administrador');
        $piece = MaintenanceUnit::factory()->create(['name' => 'Pieza', 'symbol' => 'pza']);
        $otherUnit = MaintenanceUnit::factory()->create(['name' => 'Metro', 'symbol' => 'm']);
        $this->actingAs($administrator, 'web');

        Livewire::test(CreateMaterial::class)
            ->assertFormSet(['unit_id' => $piece->id])
            ->fillForm([
                'code' => ' kp257 ',
                'name' => 'Balasto tipo basáltico',
                'material_group_id' => MaterialGroup::factory()->create(['name' => 'Otros'])->id,
                'type' => MaterialType::Nuevo->value,
                'unit_id' => $otherUnit->id,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified();
        $material = Material::query()->where('code', 'KP257')->firstOrFail();

        $this->assertDatabaseCount('maintenance_units', 2);

        Livewire::test(EditMaterial::class, ['record' => $material->id])
            ->fillForm(['name' => 'Balasto basáltico actualizado'])
            ->call('save')
            ->assertHasNoFormErrors();

        Livewire::test(ListMaterials::class)
            ->callAction(TestAction::make('toggleActive')->table($material))
            ->assertNotified();

        $this->assertSame('Balasto basáltico actualizado', $material->fresh()->name);
        $this->assertSame($otherUnit->id, $material->fresh()->unit_id);
        $this->assertFalse($material->fresh()->is_active);

        Livewire::test(ListMaterials::class)
            ->callAction(TestAction::make('toggleActive')->table($material->fresh()))
            ->assertNotified();

        $this->assertSame($material->id, $material->fresh()->id);
        $this->assertTrue($material->fresh()->is_active);
    }

    public function test_filament_lists_searches_and_filters_materials(): void
    {
        $administrator = User::factory()->create()->assignRole('Administrador');
        $recobro = Material::factory()->create([
            'code' => 'KP073',
            'material_group_id' => MaterialGroup::factory()->create(['name' => 'Riel'])->id,
            'type' => MaterialType::Recobro,
            'is_active' => false,
        ]);
        $new = Material::factory()->create([
            'code' => 'KP072',
            'material_group_id' => MaterialGroup::factory()->create(['name' => 'Durmientes'])->id,
            'type' => MaterialType::Nuevo,
        ]);
        $this->actingAs($administrator, 'web');

        Livewire::test(ListMaterials::class)
            ->searchTable('KP073')
            ->assertCanSeeTableRecords([$recobro])
            ->assertCanNotSeeTableRecords([$new]);

        Livewire::test(ListMaterials::class)
            ->filterTable('type', MaterialType::Recobro->value)
            ->assertCanSeeTableRecords([$recobro])
            ->assertCanNotSeeTableRecords([$new]);

        Livewire::test(ListMaterials::class)
            ->filterTable('material_group_id', $recobro->material_group_id)
            ->assertCanSeeTableRecords([$recobro])
            ->assertCanNotSeeTableRecords([$new]);

        Livewire::test(ListMaterials::class)
            ->filterTable('is_active', false)
            ->assertCanSeeTableRecords([$recobro])
            ->assertCanNotSeeTableRecords([$new]);
    }

    public function test_only_administrator_can_manage_materials_and_the_supervisor_panel_has_no_resource(): void
    {
        $administrator = User::factory()->create()->assignRole('Administrador');
        $manager = User::factory()->create()->assignRole('Jefe de supervisores');
        $supervisor = User::factory()->create()->assignRole('Supervisor');
        $material = Material::factory()->create();

        $this->assertTrue(Gate::forUser($administrator)->allows('create', Material::class));
        $this->assertTrue(Gate::forUser($administrator)->allows('update', $material));
        $this->assertTrue(Gate::forUser($manager)->allows('view', $material));
        $this->assertFalse(Gate::forUser($manager)->allows('create', Material::class));
        $this->assertFalse(Gate::forUser($manager)->allows('update', $material));
        $this->assertFalse(Gate::forUser($supervisor)->allows('view', $material));
        $this->assertFalse(Gate::forUser($supervisor)->allows('create', Material::class));
        $this->assertFalse(Gate::forUser($supervisor)->allows('update', $material));

        $this->actingAs($manager, 'web');
        $this->get(MaterialResource::getUrl())->assertOk();
        $this->get(MaterialResource::getUrl('create'))->assertForbidden();
        $this->get(MaterialResource::getUrl('edit', ['record' => $material]))->assertForbidden();

        $this->actingAs($supervisor, 'web');
        $this->get(MaterialResource::getUrl())->assertForbidden();
    }

    public function test_material_form_requires_a_unit_when_pieza_is_not_available(): void
    {
        $administrator = User::factory()->create()->assignRole('Administrador');
        $this->actingAs($administrator, 'web');

        Livewire::test(CreateMaterial::class)
            ->assertFormSet(['unit_id' => null])
            ->fillForm([
                'code' => 'KP300',
                'name' => 'Material de prueba',
                'material_group_id' => MaterialGroup::factory()->create(['name' => 'Otros'])->id,
                'type' => MaterialType::Nuevo->value,
                'unit_id' => null,
            ])
            ->call('create')
            ->assertHasFormErrors(['unit_id' => 'required']);
    }
}
