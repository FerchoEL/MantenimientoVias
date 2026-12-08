<?php

namespace Tests\Feature;

use App\Filament\Resources\MaterialGroups\MaterialGroupResource;
use App\Filament\Resources\MaterialGroups\Pages\CreateMaterialGroup;
use App\Filament\Resources\MaterialGroups\Pages\EditMaterialGroup;
use App\Filament\Resources\MaterialGroups\Pages\ListMaterialGroups;
use App\Models\Material;
use App\Models\MaterialGroup;
use App\Models\User;
use Database\Seeders\MaterialGroupSeeder;
use Database\Seeders\RolePermissionSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\DatabaseTestCase;

class MaterialGroupCatalogTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_authorized_initial_groups_are_created_idempotently_without_overwriting_existing_records(): void
    {
        $this->seed(MaterialGroupSeeder::class);
        $durmientes = MaterialGroup::query()->where('name', 'Durmientes')->firstOrFail();
        $durmientes->update(['is_active' => false]);

        $this->seed(MaterialGroupSeeder::class);

        $this->assertDatabaseCount('material_groups', 5);
        $this->assertSame($durmientes->id, MaterialGroup::query()->where('name', 'Durmientes')->value('id'));
        $this->assertFalse((bool) MaterialGroup::query()->whereKey($durmientes->id)->value('is_active'));
        $this->assertSame([
            'Accesorios',
            'Durmientes',
            'Elementos de Herraje',
            'Otros',
            'Riel',
        ], MaterialGroup::query()->orderBy('name')->pluck('name')->all());
    }

    public function test_group_name_is_trimmed_and_duplicate_names_are_rejected_without_changing_case(): void
    {
        $group = MaterialGroup::factory()->create(['name' => '  Elementos de Herraje  ']);

        $this->assertSame('Elementos de Herraje', $group->fresh()->name);

        $this->expectException(ValidationException::class);
        MaterialGroup::factory()->create(['name' => 'elementos de herraje']);
    }

    public function test_group_requires_a_name(): void
    {
        $this->expectException(ValidationException::class);
        MaterialGroup::factory()->create(['name' => '   ']);
    }

    public function test_group_cannot_be_deleted_and_its_foreign_key_preserves_material_relationships(): void
    {
        $group = MaterialGroup::factory()->create();
        $material = Material::factory()->create(['material_group_id' => $group->id]);

        $this->assertDatabaseHas('materials', [
            'id' => $material->id,
            'material_group_id' => $group->id,
        ]);

        try {
            $group->delete();
            $this->fail('A material group was physically deleted through Eloquent.');
        } catch (ValidationException $exception) {
            $this->assertNotEmpty($exception->errors());
        }

        $this->assertModelExists($group);

        $this->expectException(QueryException::class);
        DB::table('material_groups')->where('id', $group->id)->delete();
    }

    public function test_administrator_can_manage_groups_in_filament_and_list_material_count(): void
    {
        $administrator = User::factory()->create()->assignRole('Administrador');
        $group = MaterialGroup::factory()->create(['name' => 'Riel']);
        Material::factory()->count(2)->create(['material_group_id' => $group->id]);
        $this->actingAs($administrator, 'web');

        Livewire::test(CreateMaterialGroup::class)
            ->fillForm(['name' => '  Señalización  ', 'is_active' => true])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified();

        $newGroup = MaterialGroup::query()->where('name', 'Señalización')->firstOrFail();

        Livewire::test(EditMaterialGroup::class, ['record' => $newGroup->id])
            ->fillForm(['name' => 'Señalización temporal'])
            ->call('save')
            ->assertHasNoFormErrors();

        Livewire::test(ListMaterialGroups::class)
            ->assertCanSeeTableRecords([$group])
            ->searchTable('Riel')
            ->assertCanSeeTableRecords([$group])
            ->callAction(TestAction::make('toggleActive')->table($newGroup))
            ->assertNotified();

        $this->assertSame(2, $group->fresh()->materials()->count());
        $this->assertFalse($newGroup->fresh()->is_active);

        Livewire::test(ListMaterialGroups::class)
            ->callAction(TestAction::make('toggleActive')->table($newGroup->fresh()))
            ->assertNotified();

        $this->assertTrue($newGroup->fresh()->is_active);
    }

    public function test_only_administrator_can_manage_groups_and_jefe_can_only_view_them(): void
    {
        $administrator = User::factory()->create()->assignRole('Administrador');
        $jefe = User::factory()->create()->assignRole('Jefe de supervisores');
        $supervisor = User::factory()->create()->assignRole('Supervisor');
        $group = MaterialGroup::factory()->create();

        $this->assertTrue(Gate::forUser($administrator)->allows('create', MaterialGroup::class));
        $this->assertTrue(Gate::forUser($administrator)->allows('update', $group));
        $this->assertTrue(Gate::forUser($jefe)->allows('view', $group));
        $this->assertFalse(Gate::forUser($jefe)->allows('create', MaterialGroup::class));
        $this->assertFalse(Gate::forUser($jefe)->allows('update', $group));
        $this->assertFalse(Gate::forUser($supervisor)->allows('view', $group));
        $this->assertTrue($jefe->can('maintenance.material-group.view'));
        $this->assertFalse($jefe->can('maintenance.material-group.create'));
        $this->assertFalse($jefe->can('maintenance.material-group.update'));

        $this->actingAs($jefe, 'web');
        $this->get(MaterialGroupResource::getUrl())->assertOk();
        $this->get(MaterialGroupResource::getUrl('create'))->assertForbidden();
        $this->get(MaterialGroupResource::getUrl('edit', ['record' => $group]))->assertForbidden();

        $this->actingAs($supervisor, 'web');
        $this->get(MaterialGroupResource::getUrl())->assertForbidden();
    }
}
