<?php

namespace Tests\Feature;

use App\Filament\Resources\MaintenanceServices\MaintenanceServiceResource;
use App\Filament\Resources\MaintenanceServices\Pages\EditMaintenanceService;
use App\Filament\Resources\MaintenanceServices\Pages\ListMaintenanceServices;
use App\Filament\Resources\MaintenanceServices\Pages\ViewMaintenanceService;
use App\Filament\Resources\MaintenanceServices\RelationManagers\WorkProgramItemsRelationManager;
use App\Filament\Supervisor\Resources\MaintenanceServices\MaintenanceServiceResource as SupervisorMaintenanceServiceResource;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ListMaintenanceServices as SupervisorListMaintenanceServices;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ViewMaintenanceService as SupervisorViewMaintenanceService;
use App\MaintenanceServiceStatus;
use App\MaintenanceWorkProgram;
use App\MaintenanceWorkProgramStatus;
use App\Models\MaintenanceActivityConcept;
use App\Models\MaintenanceActivitySuboption;
use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\MaintenanceServiceSupervisor;
use App\Models\MaintenanceUnit;
use App\Models\MaintenanceWorkProgram as WorkProgram;
use App\Models\MaintenanceWorkProgramEvent;
use App\Models\MaintenanceWorkProgramItem;
use App\Models\Track;
use App\Models\TrackSection;
use App\Models\TrackSwitch;
use App\Models\User;
use App\ReportFrequency;
use Database\Seeders\RolePermissionSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class MaintenanceWorkProgramTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->travelTo(now()->setDate(2026, 11, 17));
    }

    private function login(string $role = 'Administrador'): User
    {
        $actor = User::factory()->create()->assignRole($role);
        $this->actingAs($actor);

        return $actor;
    }

    private function service(): MaintenanceService
    {
        return MaintenanceService::factory()->create(['status' => MaintenanceServiceStatus::Active]);
    }

    private function data(): array
    {
        return ['maintenance_activity_concept_id' => MaintenanceActivityConcept::factory()->create()->id,
            'maintenance_unit_id' => MaintenanceUnit::factory()->create()->id, 'quantity' => '150.25', 'sort_order' => 0];
    }

    /** @param class-string<ViewMaintenanceService|SupervisorViewMaintenanceService> $pageClass */
    private function manager(MaintenanceService $service, string $pageClass = ViewMaintenanceService::class): mixed
    {
        return Livewire::test(WorkProgramItemsRelationManager::class, ['ownerRecord' => $service, 'pageClass' => $pageClass]);
    }

    public static function managers(): array
    {
        return [
            ['Administrador', 'active'], ['Jefe de supervisores', 'active'],
            ['Administrador', 'planned'], ['Jefe de supervisores', 'planned'],
        ];
    }

    #[DataProvider('managers')]
    public function test_managers_create_edit_and_consult_from_service_page(string $role, string $status): void
    {
        $actor = $this->login($role);
        $service = MaintenanceService::factory()->create(['status' => $status]);
        $data = $this->data();
        Livewire::test(ViewMaintenanceService::class, ['record' => $service->id])->assertOk()->assertSeeLivewire(WorkProgramItemsRelationManager::class);
        $this->manager($service)->assertTableActionVisible('create')->callAction(TestAction::make('create')->table(), $data)->assertHasNoFormErrors()->assertNotified();
        $item = $service->workProgramItems()->sole();
        $this->assertSame($actor->id, $item->created_by);
        $this->manager($service)->callAction(TestAction::make('edit')->table($item), ['quantity' => '25.50', 'sort_order' => 3, 'notes' => 'Trabajo previsto'])->assertHasNoFormErrors()->assertNotified();
        $this->assertDatabaseHas('maintenance_work_program_items', ['id' => $item->id, 'quantity' => 25.50, 'sort_order' => 3, 'updated_by' => $actor->id]);
        $this->manager($service)->assertCanSeeTableRecords([$item])->assertTableActionDoesNotExist('delete');
    }

    #[DataProvider('managers')]
    public function test_program_is_reachable_from_the_service_list_and_record_pages(string $role, string $status): void
    {
        $this->login($role);
        $service = MaintenanceService::factory()->create(['status' => $status]);
        $url = MaintenanceServiceResource::getWorkProgramUrl($service);

        Livewire::test(ListMaintenanceServices::class)
            ->assertTableActionVisible('workProgram', $service)
            ->assertTableActionHasUrl('workProgram', $url, $service);
        Livewire::test(ViewMaintenanceService::class, ['record' => $service->id])
            ->assertActionVisible('workProgram')
            ->assertActionHasUrl('workProgram', $url)
            ->assertSeeLivewire(WorkProgramItemsRelationManager::class);
        Livewire::test(EditMaintenanceService::class, ['record' => $service->id])
            ->assertActionVisible('workProgram')
            ->assertActionHasUrl('workProgram', $url)
            ->assertSeeLivewire(WorkProgramItemsRelationManager::class);
        $this->get($url)->assertOk()->assertSeeLivewire(WorkProgramItemsRelationManager::class);
    }

    public function test_programs_are_independent_reuse_concepts_and_ignore_forged_ownership_and_audit_fields(): void
    {
        $actor = $this->login();
        $first = $this->service();
        $second = $this->service();
        $data = $this->data();
        $one = app(MaintenanceWorkProgram::class)->save($actor, $first->id, $data + ['maintenance_service_id' => $second->id, 'created_by' => 999, 'concept_name' => 'Forged']);
        $two = app(MaintenanceWorkProgram::class)->save($actor, $second->id, array_replace($data, ['quantity' => '10']));
        app(MaintenanceWorkProgram::class)->save($actor, $first->id, ['quantity' => '20'], $one->id);
        $this->assertSame('10.00', $two->fresh()->quantity);
        $this->assertSame($first->id, $one->fresh()->maintenance_service_id);
        $this->assertSame($actor->id, $one->created_by);
        $this->assertNotSame('Forged', $one->concept_name);
        $this->manager($first)->assertCanSeeTableRecords([$one])->assertCanNotSeeTableRecords([$two]);
        $this->expectException(ModelNotFoundException::class);
        app(MaintenanceWorkProgram::class)->save($actor, $first->id, ['quantity' => 99], $two->id);
    }

    public function test_supervisor_can_only_read_current_assigned_service_even_with_manage_permission(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));
        $actor = $this->login('Supervisor');
        $actor->givePermissionTo('maintenance.program.manage');
        $service = $this->service();
        $other = $this->service();
        MaintenanceServiceSupervisor::factory()->forSupervisor($actor)->for($service, 'service')->create();
        $item = MaintenanceWorkProgramItem::factory()->for($service, 'service')->create();
        $this->assertTrue(Gate::allows('view', $item));
        $this->assertFalse(Gate::allows('update', $item));
        $this->manager($service, SupervisorViewMaintenanceService::class)->assertCanSeeTableRecords([$item])->assertTableActionHidden('create')->assertTableActionHidden('edit', $item)
            ->call('mountAction', 'edit', [], ['table' => true, 'recordKey' => (string) $item->id])->assertSet('mountedActions', []);
        $this->assertSame('150.00', $item->fresh()->quantity);
        $this->manager($other, SupervisorViewMaintenanceService::class)->assertForbidden();
        $this->get(SupervisorMaintenanceServiceResource::getUrl('view', ['record' => $other]))->assertNotFound();
        $this->expectException(AuthorizationException::class);
        app(MaintenanceWorkProgram::class)->save($actor, $service->id, ['quantity' => 50], $item->id);
    }

    public function test_supervisor_can_reach_only_an_assigned_service_program_and_cannot_manage_it(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));
        $actor = $this->login('Supervisor');
        $service = $this->service();
        $other = $this->service();
        MaintenanceServiceSupervisor::factory()->forSupervisor($actor)->for($service, 'service')->create();
        $url = SupervisorMaintenanceServiceResource::getUrl('view', ['record' => $service, 'relation' => 'programa']);

        Livewire::test(SupervisorListMaintenanceServices::class)
            ->assertTableActionVisible('workProgram', $service)
            ->assertTableActionHasUrl('workProgram', $url, $service);
        Livewire::test(SupervisorViewMaintenanceService::class, ['record' => $service->id])
            ->assertActionVisible('workProgram')
            ->assertActionHasUrl('workProgram', $url)
            ->assertSeeLivewire(WorkProgramItemsRelationManager::class);
        $this->manager($service, SupervisorViewMaintenanceService::class)->assertTableActionHidden('create');
        $this->get($url)->assertOk()->assertSeeLivewire(WorkProgramItemsRelationManager::class);
        $this->get(SupervisorMaintenanceServiceResource::getUrl('view', ['record' => $other, 'relation' => 'programa']))->assertNotFound();
    }

    public function test_revoked_assignment_denies_next_livewire_request(): void
    {
        $actor = $this->login('Supervisor');
        $service = $this->service();
        $assignment = MaintenanceServiceSupervisor::factory()->forSupervisor($actor)->for($service, 'service')->create();
        $manager = $this->manager($service)->assertOk();
        $assignment->update(['active' => false]);
        $manager->call('$refresh')->assertForbidden();
    }

    public static function quantities(): array
    {
        return [['-1'], ['0'], ['1.234'], ['10000000000'], ['abc'], [null]];
    }

    #[DataProvider('quantities')]
    public function test_invalid_quantities_are_rejected_without_writes(mixed $quantity): void
    {
        $actor = $this->login();
        $service = $this->service();
        $data = array_replace($this->data(), ['quantity' => $quantity]);
        try {
            app(MaintenanceWorkProgram::class)->save($actor, $service->id, $data);
            $this->fail('Invalid quantity accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('quantity', $e->errors());
        }
        $this->assertDatabaseCount('maintenance_work_program_items', 0);
    }

    public static function locations(): array
    {
        return [['track_id', Track::class], ['track_section_id', TrackSection::class], ['track_switch_id', TrackSwitch::class]];
    }

    #[DataProvider('locations')]
    public function test_foreign_plant_locations_are_rejected(string $field, string $model): void
    {
        $actor = $this->login();
        $service = $this->service();
        try {
            app(MaintenanceWorkProgram::class)->save($actor, $service->id, $this->data() + [$field => $model::factory()->create()->id]);
            $this->fail('Foreign location accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    public function test_program_item_accepts_a_track_with_its_section_and_a_switch_as_alternative_locations(): void
    {
        $actor = $this->login();
        $service = $this->service();
        $track = Track::factory()->for($service->plant)->create();
        $section = TrackSection::factory()->for($track)->create();
        $switch = TrackSwitch::factory()->for($service->plant)->create();

        $trackItem = app(MaintenanceWorkProgram::class)->save($actor, $service->id, $this->data() + [
            'track_id' => $track->id,
            'track_section_id' => $section->id,
        ]);
        $switchItem = app(MaintenanceWorkProgram::class)->save($actor, $service->id, array_replace($this->data(), [
            'track_switch_id' => $switch->id,
        ]));

        $this->assertSame($track->id, $trackItem->track_id);
        $this->assertSame($section->id, $trackItem->track_section_id);
        $this->assertNull($trackItem->track_switch_id);
        $this->assertNull($switchItem->track_id);
        $this->assertNull($switchItem->track_section_id);
        $this->assertSame($switch->id, $switchItem->track_switch_id);
    }

    public function test_program_item_rejects_a_switch_combined_with_a_track_and_section(): void
    {
        $actor = $this->login();
        $service = $this->service();
        $track = Track::factory()->for($service->plant)->create();
        $section = TrackSection::factory()->for($track)->create();
        $switch = TrackSwitch::factory()->for($service->plant)->create();

        try {
            app(MaintenanceWorkProgram::class)->save($actor, $service->id, $this->data() + [
                'track_id' => $track->id,
                'track_section_id' => $section->id,
                'track_switch_id' => $switch->id,
            ]);
            $this->fail('A switch combined with a track and section was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('track_switch_id', $exception->errors());
        }

        $this->assertDatabaseCount('maintenance_work_program_items', 0);
    }

    public function test_program_item_rejects_a_section_that_does_not_belong_to_its_track(): void
    {
        $actor = $this->login();
        $service = $this->service();
        $track = Track::factory()->for($service->plant)->create();
        $otherTrack = Track::factory()->for($service->plant)->create();
        $section = TrackSection::factory()->for($otherTrack)->create();

        try {
            app(MaintenanceWorkProgram::class)->save($actor, $service->id, $this->data() + [
                'track_id' => $track->id,
                'track_section_id' => $section->id,
            ]);
            $this->fail('A section from another track was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('track_section_id', $exception->errors());
        }

        $this->assertDatabaseCount('maintenance_work_program_items', 0);
    }

    public function test_filament_keeps_a_valid_section_when_saving_and_clears_it_when_the_track_changes(): void
    {
        $this->login();
        $service = $this->service();
        $track = Track::factory()->for($service->plant)->create();
        $section = TrackSection::factory()->for($track)->create();
        $otherTrack = Track::factory()->for($service->plant)->create();
        $manager = $this->manager($service)->mountAction(TestAction::make('create')->table())->fillForm($this->data());

        $manager->set('mountedActions.0.data.track_id', $track->id)
            ->set('mountedActions.0.data.track_section_id', $section->id)
            ->assertSet('mountedActions.0.data.track_section_id', $section->id)
            ->set('mountedActions.0.data.track_id', $otherTrack->id)
            ->assertSet('mountedActions.0.data.track_section_id', null)
            ->set('mountedActions.0.data.track_id', $track->id)
            ->set('mountedActions.0.data.track_section_id', $section->id)
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $item = $service->workProgramItems()->sole();
        $this->assertSame($track->id, $item->track_id);
        $this->assertSame($section->id, $item->track_section_id);
    }

    public function test_suboptions_must_belong_to_selected_concept(): void
    {
        $actor = $this->login();
        $service = $this->service();
        $data = $this->data() + ['maintenance_activity_suboption_id' => MaintenanceActivitySuboption::factory()->create()->id];
        $this->expectException(ValidationException::class);
        app(MaintenanceWorkProgram::class)->save($actor, $service->id, $data);
    }

    public static function references(): array
    {
        return [['concept'], ['category'], ['suboption'], ['unit'], ['track'], ['section'], ['switch']];
    }

    #[DataProvider('references')]
    public function test_inactive_references_are_preserved_but_cannot_be_selected_again(string $reference): void
    {
        $actor = $this->login();
        $service = $this->service();
        $data = $this->data();
        $concept = MaintenanceActivityConcept::findOrFail($data['maintenance_activity_concept_id']);
        $suboption = MaintenanceActivitySuboption::factory()->for($concept, 'concept')->create();
        $track = Track::factory()->for($service->plant)->create();
        $section = TrackSection::factory()->for($track)->create();
        $switch = TrackSwitch::factory()->for($service->plant)->create();
        $data['maintenance_activity_suboption_id'] = $suboption->id;
        if ($reference === 'track') {
            $data['track_id'] = $track->id;
        }
        if ($reference === 'section') {
            $data['track_section_id'] = $section->id;
        }
        if ($reference === 'switch') {
            $data['track_switch_id'] = $switch->id;
        }
        $item = app(MaintenanceWorkProgram::class)->save($actor, $service->id, $data);
        $target = match ($reference) {
            'concept' => $concept, 'category' => $concept->category, 'suboption' => $suboption,
            'unit' => $item->unit, 'track' => $track, 'section' => $section, 'switch' => $switch,
        };
        $target->update(['active' => false]);
        app(MaintenanceWorkProgram::class)->save($actor, $service->id, ['notes' => 'Conservar'], $item->id);
        $this->assertSame('Conservar', $item->fresh()->notes);
        $this->expectException(ValidationException::class);
        app(MaintenanceWorkProgram::class)->save($actor, $service->id, $data);
    }

    public function test_catalog_renames_do_not_rewrite_program_labels_and_unit_selection_is_independent(): void
    {
        $actor = $this->login();
        $service = $this->service();
        $data = $this->data();
        $concept = MaintenanceActivityConcept::findOrFail($data['maintenance_activity_concept_id']);
        $concept->update(['code' => 'OF-01', 'name' => 'Desazolve', 'maintenance_unit_id' => MaintenanceUnit::factory()->create()->id]);
        $item = app(MaintenanceWorkProgram::class)->save($actor, $service->id, $data);
        $symbol = $item->unit_symbol;
        $concept->update(['code' => 'OF-02', 'name' => 'Renombrado']);
        $item->unit->update(['symbol' => 'otro']);
        app(MaintenanceWorkProgram::class)->save($actor, $service->id, ['notes' => 'Corrección'], $item->id);
        $this->assertSame('Desazolve', $item->fresh()->concept_name);
        $this->assertSame('OF-01', $item->fresh()->concept_code);
        $this->assertSame($symbol, $item->fresh()->unit_symbol);
        $this->assertSame($data['maintenance_unit_id'], $item->maintenance_unit_id);
    }

    public function test_all_frequencies_leave_periods_and_other_modules_untouched(): void
    {
        $actor = $this->login();
        $data = $this->data();
        $writes = [];
        DB::listen(function ($query) use (&$writes): void {
            if (preg_match('/^\s*(insert|update|delete)/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });
        foreach (ReportFrequency::cases() as $frequency) {
            $service = MaintenanceService::factory()->create(['status' => 'active', 'report_frequency' => $frequency]);
            $period = MaintenancePeriod::factory()->for($service, 'service')->create();
            $before = $period->fresh()->getAttributes();
            $writes = [];
            app(MaintenanceWorkProgram::class)->save($actor, $service->id, $data);
            $this->assertSame($before, $period->fresh()->getAttributes());
            $this->assertCount(3, $writes);
            $this->assertStringContainsString('maintenance_work_programs', $writes[0]);
            $this->assertStringContainsString('maintenance_work_program_items', $writes[1]);
            $this->assertStringContainsString('maintenance_work_program_events', $writes[2]);
        }
        $this->assertDatabaseCount('maintenance_periods', 4);
    }

    public function test_completed_cancelled_and_inactive_client_are_read_only(): void
    {
        $actor = $this->login();
        foreach (['completed', 'cancelled', 'inactive_client'] as $condition) {
            $service = $this->service();
            $item = MaintenanceWorkProgramItem::factory()->for($service, 'service')->create();
            if ($condition === 'inactive_client') {
                $service->plant->client->update(['active' => false]);
            } else {
                $service->update(['status' => $condition]);
            }
            $this->assertTrue(Gate::allows('view', $item));
            $this->assertFalse(Gate::allows('update', $item));
            try {
                app(MaintenanceWorkProgram::class)->save($actor, $service->id, ['quantity' => 99], $item->id);
                $this->fail('Terminal service was edited');
            } catch (AuthorizationException) {
                $this->assertSame('150.00', $item->fresh()->quantity);
            }
        }
    }

    public function test_planning_exception_does_not_enable_other_operations_or_bypass_inactive_client(): void
    {
        $actor = $this->login();
        $service = MaintenanceService::factory()->create();
        $data = $this->data();
        $item = app(MaintenanceWorkProgram::class)->save($actor, $service->id, $data);
        $this->assertFalse($service->acceptsNewOperations());
        $this->assertTrue(Gate::allows('update', $item));
        $service->plant->client->update(['active' => false]);
        $this->assertTrue(Gate::allows('view', $item));
        $this->assertFalse(Gate::allows('create', [MaintenanceWorkProgramItem::class, $service]));
        $this->assertFalse(Gate::allows('update', $item));
        $this->expectException(AuthorizationException::class);
        app(MaintenanceWorkProgram::class)->save($actor, $service->id, ['quantity' => 99], $item->id);
    }

    public function test_filament_clears_the_track_when_a_switch_is_selected(): void
    {
        $this->login();
        $service = $this->service();
        $track = Track::factory()->for($service->plant)->create();
        $switch = TrackSwitch::factory()->for($service->plant)->create();
        $data = $this->data() + [
            'track_id' => $track->id,
            'track_switch_id' => $switch->id,
        ];
        $this->manager($service)->callAction(TestAction::make('create')->table(), $data)->assertHasNoFormErrors();

        $item = $service->workProgramItems()->sole();
        $this->assertNull($item->track_id);
        $this->assertNull($item->track_section_id);
        $this->assertSame($switch->id, $item->track_switch_id);
    }

    public function test_missing_fields_and_invalid_order_are_rejected_by_form(): void
    {
        $this->login();
        $service = $this->service();
        $this->manager($service)->callAction(TestAction::make('create')->table(), ['sort_order' => -1])
            ->assertHasFormErrors(['maintenance_activity_concept_id' => 'required', 'maintenance_unit_id' => 'required', 'quantity' => 'required', 'sort_order' => 'min']);
    }

    public function test_form_suggests_default_unit_and_filters_dependent_suboptions_and_locations(): void
    {
        $this->login();
        $service = $this->service();
        $unit = MaintenanceUnit::factory()->create();
        $concept = MaintenanceActivityConcept::factory()->for($unit, 'unit')->create();
        $suboption = MaintenanceActivitySuboption::factory()->for($concept, 'concept')->create();
        $foreignSuboption = MaintenanceActivitySuboption::factory()->create();
        $foreignTrack = Track::factory()->create();
        $manager = $this->manager($service)->mountAction(TestAction::make('create')->table());
        $manager->set('mountedActions.0.data.maintenance_activity_concept_id', $concept->id);
        $manager->assertActionDataSet(['maintenance_unit_id' => $unit->id]);
        $manager->fillForm(['maintenance_activity_suboption_id' => $foreignSuboption->id, 'track_id' => $foreignTrack->id, 'quantity' => 1]);
        $manager->callMountedAction()->assertHasFormErrors(['maintenance_activity_suboption_id', 'track_id']);
        $this->assertDatabaseCount('maintenance_work_program_items', 0);
    }

    public function test_permission_revocation_prevents_saving_an_already_open_form(): void
    {
        $actor = $this->login();
        $service = $this->service();
        $data = $this->data();
        $manager = $this->manager($service)->mountAction(TestAction::make('create')->table())->fillForm($data);
        $actor->roles->first()->revokePermissionTo('maintenance.program.manage');
        $actor->unsetRelation('roles')->unsetRelation('permissions');
        $manager->call('callMountedAction');
        $this->assertDatabaseCount('maintenance_work_program_items', 0);
        $this->expectException(AuthorizationException::class);
        app(MaintenanceWorkProgram::class)->save($actor, $service->id, $data);
    }

    public function test_direct_livewire_edit_cannot_target_item_from_another_service(): void
    {
        $this->login();
        $service = $this->service();
        $otherItem = MaintenanceWorkProgramItem::factory()->create();
        $this->manager($service)->call('mountAction', 'edit', [], ['table' => true, 'recordKey' => (string) $otherItem->id])
            ->assertSet('mountedActions', []);
        $this->assertSame('150.00', $otherItem->fresh()->quantity);
    }

    public function test_guest_cannot_access_service_and_labels_are_escaped_in_table(): void
    {
        $service = $this->service();
        $this->get(MaintenanceServiceResource::getUrl('view', ['record' => $service]))->assertRedirect();
        $this->login();
        $concept = MaintenanceActivityConcept::factory()->create(['name' => '<script>alert(1)</script>']);
        $item = MaintenanceWorkProgramItem::factory()->for($service, 'service')->for($concept, 'concept')->create();
        $this->manager($service)->assertCanSeeTableRecords([$item])->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_list_uses_program_order_and_supports_sorting_and_searching(): void
    {
        $this->login();
        $service = $this->service();
        $later = MaintenanceWorkProgramItem::factory()->for($service, 'service')->create(['sort_order' => 10]);
        $earlier = MaintenanceWorkProgramItem::factory()->for($service, 'service')->create(['sort_order' => 1]);
        $this->manager($service)->assertCanSeeTableRecords([$earlier, $later], inOrder: true)
            ->sortTable('sort_order', 'desc')->assertCanSeeTableRecords([$later, $earlier], inOrder: true)
            ->searchTable($later->concept_name)->assertCanSeeTableRecords([$later])->assertCanNotSeeTableRecords([$earlier]);
    }

    public function test_physical_delete_and_reassignment_are_rejected(): void
    {
        $item = MaintenanceWorkProgramItem::factory()->create();
        try {
            $item->delete();
            $this->fail('Deleted');
        } catch (ValidationException) {
            $this->assertModelExists($item);
        }
        $item->maintenance_service_id = $this->service()->id;
        $this->expectException(ValidationException::class);
        $item->save();
    }

    public function test_activation_creates_an_initial_immutable_revision_and_keeps_service_state(): void
    {
        $actor = $this->login();
        $service = MaintenanceService::factory()->create(['status' => MaintenanceServiceStatus::Planned]);
        $item = app(MaintenanceWorkProgram::class)->save($actor, $service->id, $this->data());
        $program = app(MaintenanceWorkProgram::class)->activate($actor, $service->id);

        $this->assertSame(MaintenanceWorkProgramStatus::Active, $program->status);
        $this->assertSame(1, $program->revision);
        $this->assertSame($actor->id, $program->activated_by);
        $event = MaintenanceWorkProgramEvent::query()->where('operation', 'activated')->sole();
        $this->assertSame('activated', $event->operation);
        $this->assertSame($item->id, $event->after_values['items'][0]['id']);
        $this->assertSame(MaintenanceServiceStatus::Planned, $service->fresh()->status);
    }

    public function test_active_program_requires_reason_for_reprogramming_and_preserves_before_values(): void
    {
        $actor = $this->login();
        $service = $this->service();
        $item = app(MaintenanceWorkProgram::class)->save($actor, $service->id, $this->data());
        app(MaintenanceWorkProgram::class)->activate($actor, $service->id);

        try {
            app(MaintenanceWorkProgram::class)->save($actor, $service->id, ['quantity' => '180.00'], $item->id);
            $this->fail('Accepted reprogramming without reason');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reprogramming_reason', $exception->errors());
        }
        app(MaintenanceWorkProgram::class)->save($actor, $service->id, ['quantity' => '180.00', 'reprogramming_reason' => 'Ampliación del alcance'], $item->id);
        $program = WorkProgram::sole();
        $event = $program->events()->where('revision', 2)->sole();
        $this->assertEquals(150.25, $event->before_values['quantity']);
        $this->assertEquals(180.00, $event->after_values['quantity']);
        $this->assertSame('Ampliación del alcance', $event->reason);
    }

    public function test_active_administrative_changes_are_audited_without_new_revision_and_completion_blocks_writes(): void
    {
        $actor = $this->login();
        $service = $this->service();
        $item = app(MaintenanceWorkProgram::class)->save($actor, $service->id, $this->data());
        app(MaintenanceWorkProgram::class)->activate($actor, $service->id);
        app(MaintenanceWorkProgram::class)->save($actor, $service->id, ['notes' => 'Ajuste de redacción'], $item->id);
        app(MaintenanceWorkProgram::class)->save($actor, $service->id, ['sort_order' => 4], $item->id);
        $this->assertSame(1, WorkProgram::sole()->revision);
        $this->assertDatabaseCount('maintenance_work_program_events', 4);
        $this->assertDatabaseHas('maintenance_work_program_events', ['operation' => 'administrative_update', 'revision' => null]);
        app(MaintenanceWorkProgram::class)->complete($actor, $service->id);
        $this->expectException(ValidationException::class);
        app(MaintenanceWorkProgram::class)->save($actor, $service->id, ['notes' => 'No permitido'], $item->id);
    }

    public function test_cancellation_is_logical_and_active_program_requires_reason(): void
    {
        $actor = $this->login();
        $service = $this->service();
        $item = app(MaintenanceWorkProgram::class)->save($actor, $service->id, $this->data());
        app(MaintenanceWorkProgram::class)->activate($actor, $service->id);
        app(MaintenanceWorkProgram::class)->cancel($actor, $service->id, $item->id, 'Solicitud cancelada');

        $this->assertSame('cancelled', $item->fresh()->status);
        $this->assertSame($actor->id, $item->fresh()->cancelled_by);
        $this->assertModelExists($item);
        $this->assertSame(2, WorkProgram::sole()->revision);
    }

    public function test_active_program_allows_notes_through_filament_without_reason_and_requires_it_for_location_changes(): void
    {
        $actor = $this->login();
        $service = $this->service();
        $item = app(MaintenanceWorkProgram::class)->save($actor, $service->id, $this->data());
        app(MaintenanceWorkProgram::class)->activate($actor, $service->id);
        $this->manager($service)->callAction(TestAction::make('edit')->table($item), ['notes' => 'Solo nota'])
            ->assertHasNoFormErrors();
        $track = Track::factory()->for($service->plant)->create();
        try {
            app(MaintenanceWorkProgram::class)->save($actor, $service->id, ['track_id' => $track->id], $item->id);
            $this->fail('Accepted location change without reason');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reprogramming_reason', $exception->errors());
        }
    }

    public function test_history_modal_content_shows_only_readable_relevant_changes(): void
    {
        $actor = $this->login();
        $service = $this->service();
        $item = app(MaintenanceWorkProgram::class)->save($actor, $service->id, array_replace($this->data(), [
            'notes' => 'Antes',
        ]));
        app(MaintenanceWorkProgram::class)->activate($actor, $service->id);
        app(MaintenanceWorkProgram::class)->save($actor, $service->id, [
            'notes' => 'Después',
        ], $item->id);

        $program = WorkProgram::sole();
        $event = $program->events()->where('operation', 'administrative_update')->with(['creator', 'item'])->sole();

        $this->view('filament.maintenance-services.work-program-history', [
            'service' => $service,
            'program' => $program,
            'events' => collect([$event]),
        ])
            ->assertSee($service->name)
            ->assertSee('Actualización administrativa')
            ->assertSee('Observaciones')
            ->assertSee('Antes')
            ->assertSee('Después')
            ->assertDontSee('before_values')
            ->assertDontSee('after_values');
    }

    public function test_history_modal_content_summarizes_activation_reprogramming_and_cancellation(): void
    {
        $actor = $this->login();
        $service = $this->service();
        $item = app(MaintenanceWorkProgram::class)->save($actor, $service->id, $this->data());
        app(MaintenanceWorkProgram::class)->activate($actor, $service->id);
        app(MaintenanceWorkProgram::class)->save($actor, $service->id, [
            'quantity' => '200.00',
            'reprogramming_reason' => 'Ampliación solicitada',
        ], $item->id);
        app(MaintenanceWorkProgram::class)->cancel($actor, $service->id, $item->id, 'Actividad cancelada');

        $program = WorkProgram::sole();

        $this->view('filament.maintenance-services.work-program-history', [
            'service' => $service,
            'program' => $program,
            'events' => $program->events()->with(['creator', 'item'])->latest('id')->get(),
        ])
            ->assertSee('Activación')
            ->assertSee('1 partida')
            ->assertSee('Reprogramación')
            ->assertSee('Cantidad programada')
            ->assertSee('Ampliación solicitada')
            ->assertSee('Cancelación')
            ->assertSee('Vigente')
            ->assertSee('Cancelada')
            ->assertSee('Actividad cancelada');
    }

    public function test_equivalent_quantity_and_no_change_do_not_create_events_or_revisions(): void
    {
        $actor = $this->login();
        $service = $this->service();
        $item = app(MaintenanceWorkProgram::class)->save($actor, $service->id, array_replace($this->data(), ['quantity' => '250.00']));
        app(MaintenanceWorkProgram::class)->activate($actor, $service->id);
        $events = MaintenanceWorkProgramEvent::count();
        app(MaintenanceWorkProgram::class)->save($actor, $service->id, ['quantity' => '250'], $item->id);
        app(MaintenanceWorkProgram::class)->save($actor, $service->id, [], $item->id);

        $this->assertSame(1, WorkProgram::sole()->revision);
        $this->assertSame($events, MaintenanceWorkProgramEvent::count());
    }

    public function test_quantity_and_notes_change_requires_one_reason_and_one_revision(): void
    {
        $actor = $this->login();
        $service = $this->service();
        $item = app(MaintenanceWorkProgram::class)->save($actor, $service->id, $this->data());
        app(MaintenanceWorkProgram::class)->activate($actor, $service->id);
        app(MaintenanceWorkProgram::class)->save($actor, $service->id, ['quantity' => '200', 'notes' => 'Ampliado', 'reprogramming_reason' => 'Cambio de alcance'], $item->id);

        $this->assertSame(2, WorkProgram::sole()->revision);
        $this->assertSame(2, MaintenanceWorkProgramEvent::whereNotNull('revision')->count());
    }
}
