<?php

namespace Tests\Feature;

use App\Filament\Resources\Plants\Pages\ManagePlantMaterials;
use App\Filament\Resources\Plants\PlantResource;
use App\MaterialType;
use App\Models\Material;
use App\Models\Plant;
use App\Models\PlantMaterial;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\DatabaseTestCase;

class PlantMaterialInterfaceTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_authorized_user_can_search_filter_and_queue_changes_across_pages(): void
    {
        $plant = Plant::factory()->create();
        $otherPlant = Plant::factory()->create();
        $new = Material::factory()->create(['code' => 'KP801', 'type' => MaterialType::Nuevo]);
        $recobro = Material::factory()->create(['code' => 'KP802', 'type' => MaterialType::Recobro]);
        $otherMaterials = Material::factory()->count(24)->create();
        $foreignAssociation = PlantMaterial::factory()->for($otherPlant)->for($new)->create();
        $this->actingAs($this->userWithRole('Jefe de supervisores'), 'web');

        $this->get(PlantResource::getUrl('materials', ['record' => $plant]))
            ->assertOk()
            ->assertSee('Materiales de la Planta')
            ->assertSee('Catálogo general')
            ->assertSee('Habilitación local')
            ->assertSee('No agregado');

        $page = Livewire::test(ManagePlantMaterials::class, ['record' => $plant->id])
            ->searchTable('KP801')
            ->assertCanSeeTableRecords([$new])
            ->assertCanNotSeeTableRecords([$recobro])
            ->searchTable('')
            ->filterTable('type', MaterialType::Nuevo)
            ->assertCanSeeTableRecords([$new])
            ->assertCanNotSeeTableRecords([$recobro])
            ->resetTableFilters()
            ->call('updateTableColumnState', 'local_enabled', (string) $new->id, true)
            ->assertSet("pendingChanges.{$new->id}", true)
            ->call('setPage', 2)
            ->call('updateTableColumnState', 'local_enabled', (string) $recobro->id, true)
            ->assertSet("pendingChanges.{$recobro->id}", true)
            ->call('saveChanges')
            ->assertSet('pendingChanges', [])
            ->assertNotified('Cambios de materiales guardados');

        $this->assertDatabaseHas('plant_materials', ['plant_id' => $plant->id, 'material_id' => $new->id, 'is_enabled' => true]);
        $this->assertDatabaseHas('plant_materials', ['plant_id' => $plant->id, 'material_id' => $recobro->id, 'is_enabled' => true]);
        $this->assertDatabaseHas('plant_materials', ['id' => $foreignAssociation->id, 'plant_id' => $otherPlant->id, 'is_enabled' => true]);
        $this->assertSame(3, PlantMaterial::count());
        $this->assertCount(24, $otherMaterials);
    }

    public function test_changes_can_be_discarded_and_reactivation_preserves_the_association(): void
    {
        $plant = Plant::factory()->create();
        $material = Material::factory()->create(['code' => 'KP803']);
        $association = PlantMaterial::factory()->for($plant)->for($material)->create(['is_enabled' => true]);
        $this->actingAs($this->userWithRole('Administrador'), 'web');

        Livewire::test(ManagePlantMaterials::class, ['record' => $plant->id])
            ->call('updateTableColumnState', 'local_enabled', (string) $material->id, false)
            ->assertSet("pendingChanges.{$material->id}", false)
            ->call('discardChanges')
            ->assertSet('pendingChanges', [])
            ->call('updateTableColumnState', 'local_enabled', (string) $material->id, false)
            ->call('saveChanges');

        $this->assertDatabaseHas('plant_materials', ['id' => $association->id, 'plant_id' => $plant->id, 'material_id' => $material->id, 'is_enabled' => false]);

        Livewire::test(ManagePlantMaterials::class, ['record' => $plant->id])
            ->call('updateTableColumnState', 'local_enabled', (string) $material->id, true)
            ->call('saveChanges');

        $this->assertDatabaseHas('plant_materials', ['id' => $association->id, 'plant_id' => $plant->id, 'material_id' => $material->id, 'is_enabled' => true]);
        $this->assertSame(1, PlantMaterial::query()->where('plant_id', $plant->id)->where('material_id', $material->id)->count());
    }

    public function test_current_page_bulk_selection_only_queues_the_selected_materials(): void
    {
        $plant = Plant::factory()->create();
        $first = Material::factory()->create(['code' => 'KP806']);
        $second = Material::factory()->create(['code' => 'KP807']);
        $untouched = Material::factory()->create(['code' => 'KP808']);
        $this->actingAs($this->userWithRole('Administrador'), 'web');

        Livewire::test(ManagePlantMaterials::class, ['record' => $plant->id])
            ->callTableBulkAction('enableSelected', [$first, $second])
            ->assertSet("pendingChanges.{$first->id}", true)
            ->assertSet("pendingChanges.{$second->id}", true)
            ->call('saveChanges');

        $this->assertDatabaseHas('plant_materials', ['plant_id' => $plant->id, 'material_id' => $first->id, 'is_enabled' => true]);
        $this->assertDatabaseHas('plant_materials', ['plant_id' => $plant->id, 'material_id' => $second->id, 'is_enabled' => true]);
        $this->assertDatabaseMissing('plant_materials', ['plant_id' => $plant->id, 'material_id' => $untouched->id]);
    }

    public function test_invalid_or_unauthorized_changes_do_not_write_partial_or_foreign_associations(): void
    {
        $plant = Plant::factory()->create();
        $otherPlant = Plant::factory()->create();
        $active = Material::factory()->create(['code' => 'KP804']);
        $inactive = Material::factory()->create(['code' => 'KP805', 'is_active' => false]);
        $foreignAssociation = PlantMaterial::factory()->for($otherPlant)->for($active)->create();
        $manager = $this->userWithRole('Jefe de supervisores');
        $this->actingAs($manager, 'web');

        $page = Livewire::test(ManagePlantMaterials::class, ['record' => $plant->id])
            ->set('pendingChanges', [$active->id => true, $inactive->id => true])
            ->call('saveChanges')
            ->assertHasErrors(['pendingChanges']);

        $this->assertDatabaseMissing('plant_materials', ['plant_id' => $plant->id, 'material_id' => $active->id]);
        $this->assertDatabaseHas('plant_materials', ['id' => $foreignAssociation->id, 'plant_id' => $otherPlant->id, 'is_enabled' => true]);

        $manager->syncRoles([]);

        $page->call('saveChanges')->assertForbidden();
        $this->assertDatabaseMissing('plant_materials', ['plant_id' => $plant->id, 'material_id' => $active->id]);
    }

    public function test_supervisor_cannot_open_the_plant_material_manager(): void
    {
        $plant = Plant::factory()->create();
        $this->actingAs($this->userWithRole('Supervisor'), 'web');

        $this->get(PlantResource::getUrl('materials', ['record' => $plant]))->assertForbidden();

        Livewire::test(ManagePlantMaterials::class, ['record' => $plant->id])
            ->assertForbidden();
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findByName($role, 'web'));

        return $user;
    }
}
