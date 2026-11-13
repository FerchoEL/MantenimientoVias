<?php

namespace Tests\Feature;

use App\Filament\Resources\MaintenanceActivityCategories\MaintenanceActivityCategoryResource;
use App\Filament\Resources\MaintenanceActivityCategories\Pages\CreateMaintenanceActivityCategory;
use App\Filament\Resources\MaintenanceActivityCategories\Pages\EditMaintenanceActivityCategory;
use App\Filament\Resources\MaintenanceActivityCategories\Pages\ListMaintenanceActivityCategories;
use App\Filament\Resources\MaintenanceActivityConcepts\MaintenanceActivityConceptResource;
use App\Filament\Resources\MaintenanceActivityConcepts\Pages\CreateMaintenanceActivityConcept;
use App\Filament\Resources\MaintenanceActivityConcepts\Pages\EditMaintenanceActivityConcept;
use App\Filament\Resources\MaintenanceActivityConcepts\Pages\ListMaintenanceActivityConcepts;
use App\Filament\Resources\MaintenanceActivitySuboptions\MaintenanceActivitySuboptionResource;
use App\Filament\Resources\MaintenanceActivitySuboptions\Pages\CreateMaintenanceActivitySuboption;
use App\Filament\Resources\MaintenanceActivitySuboptions\Pages\EditMaintenanceActivitySuboption;
use App\Filament\Resources\MaintenanceActivitySuboptions\Pages\ListMaintenanceActivitySuboptions;
use App\Filament\Resources\MaintenanceUnits\MaintenanceUnitResource;
use App\Filament\Resources\MaintenanceUnits\Pages\CreateMaintenanceUnit;
use App\Filament\Resources\MaintenanceUnits\Pages\EditMaintenanceUnit;
use App\Filament\Resources\MaintenanceUnits\Pages\ListMaintenanceUnits;
use App\Models\MaintenanceActivityCategory;
use App\Models\MaintenanceActivityConcept;
use App\Models\MaintenanceActivitySuboption;
use App\Models\MaintenanceUnit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class MaintenanceActivityCatalogInterfaceTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_suboption_table_filters_by_the_related_category_without_altering_the_persisted_relationship(): void
    {
        $manager = User::factory()->create()->assignRole('Administrador');
        $firstCategory = MaintenanceActivityCategory::factory()->create(['name' => 'Correctivo']);
        $secondCategory = MaintenanceActivityCategory::factory()->create(['name' => 'Preventivo']);
        $firstConcept = MaintenanceActivityConcept::factory()->for($firstCategory, 'category')->create();
        $secondConcept = MaintenanceActivityConcept::factory()->for($secondCategory, 'category')->create();
        $firstSuboption = MaintenanceActivitySuboption::factory()->for($firstConcept, 'concept')->create();
        $secondSuboption = MaintenanceActivitySuboption::factory()->for($secondConcept, 'concept')->create();
        $this->actingAs($manager, 'web');

        Livewire::test(ListMaintenanceActivitySuboptions::class)
            ->filterTable('maintenance_activity_category_id', $firstCategory->id)
            ->assertCanSeeTableRecords([$firstSuboption])
            ->assertCanNotSeeTableRecords([$secondSuboption]);

        $this->assertSame($firstConcept->id, $firstSuboption->fresh()->maintenance_activity_concept_id);
    }

    #[DataProvider('catalogManagers')]
    public function test_catalog_managers_can_see_create_actions_and_open_create_and_edit_pages(string $role): void
    {
        $manager = User::factory()->create()->assignRole($role);
        $category = MaintenanceActivityCategory::factory()->create();
        $concept = MaintenanceActivityConcept::factory()->for($category, 'category')->create();
        $suboption = MaintenanceActivitySuboption::factory()->for($concept, 'concept')->create();
        $unit = MaintenanceUnit::factory()->create();
        $this->actingAs($manager, 'web');

        foreach ($this->catalogResources() as [$resource, $listPage, $createPage, $editPage, $record]) {
            $this->assertTrue($resource::canCreate());
            $this->assertTrue(Gate::forUser($manager)->allows('create', $resource::getModel()));
            $this->get($resource::getUrl('create'))->assertOk();
            $this->get($resource::getUrl('edit', ['record' => $record]))->assertOk();
            Livewire::test($listPage)->assertOk()->assertActionVisible('create');
            Livewire::test($createPage)->assertOk();
            Livewire::test($editPage, ['record' => $record->id])->assertOk();
        }
    }

    public function test_supervisor_cannot_see_or_invoke_catalog_create_actions_or_pages(): void
    {
        $supervisor = User::factory()->create()->assignRole('Supervisor');
        $this->actingAs($supervisor, 'web');

        foreach ($this->catalogResources() as [$resource, $listPage, $createPage, $editPage, $record]) {
            $this->assertFalse($resource::canCreate());
            $this->assertFalse(Gate::forUser($supervisor)->allows('create', $resource::getModel()));
            $this->get($resource::getUrl('create'))->assertForbidden();
            $this->get($resource::getUrl('edit', ['record' => $record]))->assertForbidden();
            Livewire::test($listPage)->assertOk()->assertActionHidden('create');
            Livewire::test($createPage)->assertForbidden();
            Livewire::test($editPage, ['record' => $record->id])->assertForbidden();
        }
    }

    public function test_manager_can_create_and_edit_all_catalog_records_through_filament_forms(): void
    {
        $manager = User::factory()->create()->assignRole('Administrador');
        $this->actingAs($manager, 'web');

        Livewire::test(CreateMaintenanceUnit::class)
            ->fillForm(['name' => 'Metro', 'symbol' => 'M', 'active' => true, 'sort_order' => 1])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified();
        $unit = MaintenanceUnit::query()->where('symbol', 'M')->firstOrFail();

        Livewire::test(CreateMaintenanceActivityCategory::class)
            ->fillForm(['name' => 'Preventivo', 'description' => 'Catálogo operativo', 'active' => true, 'sort_order' => 1])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified();
        $category = MaintenanceActivityCategory::query()->where('name', 'Preventivo')->firstOrFail();

        Livewire::test(CreateMaintenanceActivityConcept::class)
            ->fillForm([
                'maintenance_activity_category_id' => $category->id,
                'code' => '01.010',
                'maintenance_unit_id' => $unit->id,
                'name' => 'Desazolve de vía',
                'active' => true,
                'sort_order' => 1,
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified();
        $concept = MaintenanceActivityConcept::query()->where('code', '01.010')->firstOrFail();

        Livewire::test(CreateMaintenanceActivitySuboption::class)
            ->fillForm([
                'maintenance_activity_concept_id' => $concept->id,
                'name' => 'Manual',
                'active' => true,
                'sort_order' => 1,
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified();
        $suboption = MaintenanceActivitySuboption::query()->where('name', 'Manual')->firstOrFail();

        Livewire::test(EditMaintenanceUnit::class, ['record' => $unit->id])
            ->fillForm(['name' => 'Metro lineal'])
            ->call('save')
            ->assertHasNoFormErrors();
        Livewire::test(EditMaintenanceActivityCategory::class, ['record' => $category->id])
            ->fillForm(['name' => 'Mantenimiento preventivo'])
            ->call('save')
            ->assertHasNoFormErrors();
        Livewire::test(EditMaintenanceActivityConcept::class, ['record' => $concept->id])
            ->fillForm(['name' => 'Desazolve de vía actualizado'])
            ->call('save')
            ->assertHasNoFormErrors();
        Livewire::test(EditMaintenanceActivitySuboption::class, ['record' => $suboption->id])
            ->fillForm(['name' => 'Manual actualizado'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Metro lineal', $unit->fresh()->name);
        $this->assertSame('Mantenimiento preventivo', $category->fresh()->name);
        $this->assertSame('Desazolve de vía actualizado', $concept->fresh()->name);
        $this->assertSame('Manual actualizado', $suboption->fresh()->name);
    }

    /** @return array<string, array{string}> */
    public static function catalogManagers(): array
    {
        return [
            'administrador' => ['Administrador'],
            'jefe de supervisores' => ['Jefe de supervisores'],
        ];
    }

    /** @return array<int, array{class-string, class-string, class-string, class-string, object}> */
    private function catalogResources(): array
    {
        $category = MaintenanceActivityCategory::factory()->create();
        $concept = MaintenanceActivityConcept::factory()->for($category, 'category')->create();
        $suboption = MaintenanceActivitySuboption::factory()->for($concept, 'concept')->create();
        $unit = MaintenanceUnit::factory()->create();

        return [
            [MaintenanceActivityCategoryResource::class, ListMaintenanceActivityCategories::class, CreateMaintenanceActivityCategory::class, EditMaintenanceActivityCategory::class, $category],
            [MaintenanceActivityConceptResource::class, ListMaintenanceActivityConcepts::class, CreateMaintenanceActivityConcept::class, EditMaintenanceActivityConcept::class, $concept],
            [MaintenanceActivitySuboptionResource::class, ListMaintenanceActivitySuboptions::class, CreateMaintenanceActivitySuboption::class, EditMaintenanceActivitySuboption::class, $suboption],
            [MaintenanceUnitResource::class, ListMaintenanceUnits::class, CreateMaintenanceUnit::class, EditMaintenanceUnit::class, $unit],
        ];
    }
}
