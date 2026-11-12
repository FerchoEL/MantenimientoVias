<?php

namespace Tests\Feature;

use App\Filament\Resources\MaintenanceActivityConcepts\Pages\CreateMaintenanceActivityConcept;
use App\Filament\Resources\MaintenanceActivityConcepts\Pages\EditMaintenanceActivityConcept;
use App\Filament\Resources\MaintenanceActivityConcepts\Pages\ListMaintenanceActivityConcepts;
use App\Models\MaintenanceActivityCategory;
use App\Models\MaintenanceActivityConcept;
use App\Models\MaintenanceUnit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\DatabaseTestCase;

class MaintenanceActivityConceptEnhancementTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_concepts_allow_an_optional_text_code_and_optional_unit(): void
    {
        $concept = MaintenanceActivityConcept::factory()->create(['code' => null, 'maintenance_unit_id' => null]);
        $unit = MaintenanceUnit::factory()->create(['name' => 'Metro', 'symbol' => 'M']);
        $coded = MaintenanceActivityConcept::factory()->create([
            'code' => '  1.01  ',
            'maintenance_unit_id' => $unit->id,
        ])->refresh();

        $this->assertNull($concept->code);
        $this->assertNull($concept->unit);
        $this->assertSame('1.01', $coded->code);
        $this->assertTrue($coded->unit->is($unit));
    }

    public function test_concept_codes_preserve_significant_zeroes_and_reject_excessive_length(): void
    {
        $concept = MaintenanceActivityConcept::factory()->create(['code' => '01.010'])->refresh();
        $this->assertSame('01.010', $concept->code);

        $invalid = MaintenanceActivityConcept::factory()->make(['code' => str_repeat('A', 31)]);
        $this->expectException(ValidationException::class);
        $invalid->save();
    }

    public function test_new_unit_assignments_require_an_active_existing_unit_but_preserve_inactive_history(): void
    {
        $active = MaintenanceUnit::factory()->create();
        $inactive = MaintenanceUnit::factory()->create(['active' => false]);
        $concept = MaintenanceActivityConcept::factory()->create(['maintenance_unit_id' => $active->id]);

        $this->expectException(ValidationException::class);
        $concept->update(['maintenance_unit_id' => $inactive->id]);
    }

    public function test_nonexistent_unit_assignments_are_rejected(): void
    {
        $invalid = MaintenanceActivityConcept::factory()->make(['maintenance_unit_id' => 999999]);

        try {
            $invalid->save();
            $this->fail('A nonexistent unit was assigned to a concept.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('maintenance_unit_id', $exception->errors());
        }
    }

    public function test_existing_inactive_unit_reference_can_be_retained_and_the_foreign_key_is_restrictive(): void
    {
        $unit = MaintenanceUnit::factory()->create();
        $concept = MaintenanceActivityConcept::factory()->create(['maintenance_unit_id' => $unit->id]);
        $unit->update(['active' => false]);
        $concept->update(['name' => 'Concepto histórico']);

        $this->assertSame($unit->id, $concept->fresh()->maintenance_unit_id);

        $this->expectException(QueryException::class);
        DB::table('maintenance_units')->where('id', $unit->id)->delete();
    }

    public function test_the_concept_form_creates_and_edits_code_and_unit_and_the_table_searches_code(): void
    {
        $user = User::factory()->create()->assignRole('Administrador');
        $category = MaintenanceActivityCategory::factory()->create();
        $unit = MaintenanceUnit::factory()->create(['name' => 'Pieza', 'symbol' => 'Pza']);
        $replacement = MaintenanceUnit::factory()->create(['name' => 'Servicio', 'symbol' => 'Ser']);
        $this->actingAs($user, 'web');

        Livewire::test(CreateMaintenanceActivityConcept::class)
            ->fillForm([
                'maintenance_activity_category_id' => $category->id,
                'code' => '  2.10  ',
                'maintenance_unit_id' => $unit->id,
                'name' => 'Relevo de material de vía',
                'active' => true,
                'sort_order' => 0,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $concept = MaintenanceActivityConcept::query()->where('code', '2.10')->firstOrFail();
        Livewire::test(EditMaintenanceActivityConcept::class, ['record' => $concept->id])
            ->fillForm(['maintenance_unit_id' => $replacement->id])
            ->call('save')
            ->assertHasNoFormErrors();
        Livewire::test(ListMaintenanceActivityConcepts::class)
            ->searchTable('2.10')
            ->assertCanSeeTableRecords([$concept->fresh()]);

        $this->assertSame($replacement->id, $concept->fresh()->maintenance_unit_id);
    }

    public function test_supervisor_cannot_modify_concept_codes_or_units(): void
    {
        $supervisor = User::factory()->create()->assignRole('Supervisor');
        $concept = MaintenanceActivityConcept::factory()->create();
        $this->actingAs($supervisor, 'web');

        Livewire::test(EditMaintenanceActivityConcept::class, ['record' => $concept->id])->assertForbidden();
    }
}
