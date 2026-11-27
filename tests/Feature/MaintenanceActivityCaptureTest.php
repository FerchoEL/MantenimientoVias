<?php

namespace Tests\Feature;

use App\Filament\Resources\MaintenanceServices\Pages\ViewMaintenanceService;
use App\Filament\Resources\MaintenanceServices\RelationManagers\ActivitiesRelationManager;
use App\MaintenanceActivityCapture;
use App\MaintenancePeriodStatus;
use App\MaintenanceServiceStatus;
use App\MaintenanceWorkProgramStatus;
use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\MaintenanceServiceSupervisor;
use App\Models\MaintenanceWorkProgram;
use App\Models\MaintenanceWorkProgramItem;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\DatabaseTestCase;

class MaintenanceActivityCaptureTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function actor(string $role = 'Administrador'): User
    {
        $this->seed(RolePermissionSeeder::class);

        return User::factory()->create()->assignRole($role);
    }

    private function service(array $attributes = []): MaintenanceService
    {
        return MaintenanceService::factory()->create(['status' => MaintenanceServiceStatus::Active, ...$attributes]);
    }

    private function item(MaintenanceService $service, MaintenanceWorkProgramStatus $status = MaintenanceWorkProgramStatus::Active): MaintenanceWorkProgramItem
    {
        MaintenanceWorkProgram::query()->create(['maintenance_service_id' => $service->id, 'status' => $status, 'revision' => 3]);

        return MaintenanceWorkProgramItem::factory()->for($service, 'service')->create();
    }

    private function create(User $actor, MaintenanceService $service, MaintenanceWorkProgramItem $item): void
    {
        MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'status' => MaintenancePeriodStatus::Open]);
        app(MaintenanceActivityCapture::class)->create($actor, $service->id, [
            'maintenance_work_program_item_id' => $item->id,
            'responsible_id' => $actor->id,
            'notes' => 'Captura de prueba',
            'execution_date' => '2026-11-05',
            'quantity' => '12.50',
        ]);
    }

    public function test_authorized_administrator_creates_a_snapshotted_activity_and_event_without_progress(): void
    {
        $actor = $this->actor();
        $service = $this->service();
        $item = $this->item($service);
        $this->create($actor, $service, $item);
        $activity = $service->activities()->sole();

        $this->assertSame($item->maintenance_activity_concept_id, $activity->maintenance_activity_concept_id);
        $this->assertSame($item->maintenance_unit_id, $activity->maintenance_unit_id);
        $this->assertSame($item->id, $activity->program_snapshot['id']);
        $this->assertSame((float) $item->quantity, (float) $activity->program_snapshot['quantity']);
        $this->assertSame(1, $activity->events()->where('operation', 'created')->count());
        $this->assertSame(1, $activity->progresses()->count());
        $this->assertSame((string) $item->quantity, (string) $item->fresh()->quantity);
        $this->assertDatabaseCount('maintenance_periods', 1);
    }

    public function test_assigned_supervisor_can_create_and_unassigned_supervisor_is_denied(): void
    {
        $assigned = $this->actor('Supervisor');
        $service = $this->service();
        $item = $this->item($service);
        MaintenanceServiceSupervisor::factory()->forSupervisor($assigned)->for($service, 'service')->create(['start_date' => now()->subDay(), 'end_date' => null]);
        $this->create($assigned, $service, $item);

        $this->expectException(AuthorizationException::class);
        $this->create($this->actor('Supervisor'), $service, $item);
    }

    public function test_draft_program_is_rejected(): void
    {
        $actor = $this->actor();
        $service = $this->service();
        $this->expectException(ValidationException::class);
        $this->create($actor, $service, $this->item($service, MaintenanceWorkProgramStatus::Draft));
    }

    public function test_completed_service_is_denied(): void
    {
        $actor = $this->actor();
        $service = $this->service(['status' => MaintenanceServiceStatus::Completed]);
        $this->expectException(AuthorizationException::class);
        $this->create($actor, $service, $this->item($service));
    }

    public function test_cancelled_item_completed_program_and_foreign_item_are_rejected_without_writes(): void
    {
        $actor = $this->actor();
        $service = $this->service();
        $item = $this->item($service);
        $item->forceFill(['status' => 'cancelled'])->save();
        $this->expectException(ValidationException::class);
        $this->create($actor, $service, $item);
    }

    public function test_foreign_item_is_not_found_through_the_service_boundary(): void
    {
        $actor = $this->actor();
        $service = $this->service();
        $foreign = $this->item($this->service());
        $this->expectException(ModelNotFoundException::class);
        $this->create($actor, $service, $foreign);
    }

    public function test_event_failure_rolls_back_the_activity(): void
    {
        $actor = $this->actor();
        $service = $this->service();
        $item = $this->item($service);
        Event::listen('eloquent.creating: App\\Models\\MaintenanceActivityEvent', function (): void {
            throw new \RuntimeException('Event failure');
        });
        try {
            $this->create($actor, $service, $item);
            $this->fail('The capture did not fail.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Event failure', $exception->getMessage());
            $this->assertDatabaseCount('maintenance_activities', 0);
            $this->assertDatabaseCount('maintenance_activity_events', 0);
        } finally {
            Event::forget('eloquent.creating: App\\Models\\MaintenanceActivityEvent');
        }
    }

    public function test_filament_capture_preloads_a_program_item_and_lists_the_saved_activity(): void
    {
        $actor = $this->actor();
        $this->actingAs($actor);
        $service = $this->service();
        $item = $this->item($service);
        MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'status' => MaintenancePeriodStatus::Open]);
        $manager = Livewire::test(ActivitiesRelationManager::class, ['ownerRecord' => $service, 'pageClass' => ViewMaintenanceService::class]);

        $manager->call('mountAction', 'create', [], ['table' => true])
            ->set('mountedActions.0.data.maintenance_work_program_item_id', $item->id)
            ->assertSet('mountedActions.0.data.maintenance_activity_concept_id', $item->maintenance_activity_concept_id)
            ->assertSet('mountedActions.0.data.maintenance_unit_id', $item->maintenance_unit_id)
            ->set('mountedActions.0.data.execution_date', '2026-11-05')
            ->set('mountedActions.0.data.quantity', '4.50')
            ->set('mountedActions.0.data.responsible_id', $actor->id)
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $manager->assertCanSeeTableRecords([$service->activities()->sole()]);
    }
}
