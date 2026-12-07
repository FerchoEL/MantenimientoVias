<?php

namespace Tests\Feature;

use App\Filament\Resources\MaintenanceServices\RelationManagers\ActivitiesRelationManager;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ViewMaintenanceService;
use App\MaintenanceActivityCapture;
use App\MaintenanceFindingCapture;
use App\MaintenancePeriodStatus;
use App\MaintenanceServiceStatus;
use App\MaintenanceWorkProgramStatus;
use App\Models\MaintenanceActivityConcept;
use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\MaintenanceServiceSupervisor;
use App\Models\MaintenanceUnit;
use App\Models\MaintenanceWorkProgram;
use App\Models\MaintenanceWorkProgramItem;
use App\Models\Track;
use App\Models\TrackSection;
use App\Models\TrackSwitch;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\DatabaseTestCase;

class MobileCaptureWorkflowTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00', config('app.timezone')));
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));
        Storage::fake('evidence');
        Storage::fake('finding-evidence');
        config([
            'maintenance.evidence.disk' => 'evidence',
            'maintenance.finding_evidence.disk' => 'finding-evidence',
        ]);
    }

    public function test_assigned_supervisor_completes_the_mobile_capture_workflow_without_changing_the_program(): void
    {
        $supervisor = User::factory()->create()->assignRole('Supervisor');
        $service = MaintenanceService::factory()->create(['status' => MaintenanceServiceStatus::Active]);
        $period = MaintenancePeriod::factory()->for($service, 'service')->create([
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-15',
            'status' => MaintenancePeriodStatus::Open,
        ]);
        MaintenanceServiceSupervisor::factory()->forSupervisor($supervisor)->for($service, 'service')->create([
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-15',
        ]);
        $track = Track::factory()->for($service->plant)->create(['name' => 'Vía móvil']);
        $section = TrackSection::factory()->for($track)->create(['name' => 'Tramo móvil']);
        $switch = TrackSwitch::factory()->for($service->plant)->create(['name' => 'Cambio móvil']);
        MaintenanceWorkProgram::query()->create([
            'maintenance_service_id' => $service->id,
            'status' => MaintenanceWorkProgramStatus::Active,
            'revision' => 1,
        ]);
        $item = MaintenanceWorkProgramItem::factory()->for($service, 'service')->create([
            'track_id' => $track->id,
            'track_section_id' => $section->id,
            'quantity' => '100.00',
        ]);
        $concept = MaintenanceActivityConcept::factory()->create();
        $unit = MaintenanceUnit::factory()->create();
        $this->actingAs($supervisor);

        $activities = Livewire::test(ActivitiesRelationManager::class, [
            'ownerRecord' => $service,
            'pageClass' => ViewMaintenanceService::class,
        ]);
        $activities->call('mountAction', 'create', [], ['table' => true])
            ->set('mountedActions.0.data.maintenance_work_program_item_id', $item->id)
            ->assertSet('mountedActions.0.data.maintenance_unit_id', $item->maintenance_unit_id)
            ->assertSet('mountedActions.0.data.selected_track_id', $track->id)
            ->assertSet('mountedActions.0.data.track_section_id', $section->id)
            ->set('mountedActions.0.data.execution_date', '2026-12-10')
            ->set('mountedActions.0.data.quantity', '4.50')
            ->set('mountedActions.0.data.completion', 'in_progress')
            ->set('mountedActions.0.data.responsible_id', $supervisor->id)
            ->callMountedAction()
            ->assertHasNoFormErrors();
        $programmed = $service->activities()->sole();

        $activities->call('mountAction', 'create', [], ['table' => true])
            ->set('mountedActions.0.data.maintenance_activity_concept_id', $concept->id)
            ->set('mountedActions.0.data.maintenance_unit_id', $unit->id)
            ->set('mountedActions.0.data.location_type', 'switch')
            ->set('mountedActions.0.data.track_switch_id', $switch->id)
            ->set('mountedActions.0.data.execution_date', '2026-12-10')
            ->set('mountedActions.0.data.quantity', '2.00')
            ->set('mountedActions.0.data.responsible_id', $supervisor->id)
            ->set('mountedActions.0.data.deviation_reason', 'Trabajo adicional detectado en campo.')
            ->callMountedAction()
            ->assertHasNoFormErrors();
        $unprogrammed = $service->activities()->where('id', '!=', $programmed->id)->sole();

        $progress = app(MaintenanceActivityCapture::class)->addProgressWithPhotos($supervisor, $service->id, $programmed->id, [
            'execution_date' => '2026-12-11',
            'quantity' => '3.25',
            'completion' => 'completed',
        ], [UploadedFile::fake()->image('avance.jpg', 40, 20)]);
        $findingWithoutPhoto = app(MaintenanceFindingCapture::class)->create($supervisor, $service->id, [
            'maintenance_period_id' => $period->id,
            'detected_at' => '2026-12-10',
            'description' => 'Hallazgo móvil sin fotografía.',
        ]);
        $findingWithPhoto = app(MaintenanceFindingCapture::class)->createWithPhotos($supervisor, $service->id, [
            'maintenance_period_id' => $period->id,
            'detected_at' => '2026-12-10',
            'description' => 'Hallazgo móvil con fotografía.',
            'track_id' => $track->id,
            'track_section_id' => $section->id,
        ], [UploadedFile::fake()->image('hallazgo.jpg', 40, 20)]);
        $findingEvidence = $findingWithPhoto->evidences()->sole();

        $this->assertSame('programmed', $programmed->origin);
        $this->assertSame('completed', $programmed->fresh()->status);
        $this->assertSame(2, $programmed->progresses()->count());
        $this->assertSame($period->id, $progress->maintenance_period_id);
        $this->assertSame(1, $programmed->evidences()->count());
        $this->assertSame('unprogrammed', $unprogrammed->origin);
        $this->assertSame($switch->id, $unprogrammed->track_switch_id);
        $this->assertSame('100.00', $item->fresh()->quantity);
        $this->assertSame($supervisor->id, $findingWithoutPhoto->created_by);
        $this->assertSame(0, $findingWithoutPhoto->evidences()->count());
        $this->assertSame($section->id, $findingWithPhoto->track_section_id);
        Storage::disk('finding-evidence')->assertExists([$findingEvidence->path, $findingEvidence->thumbnail_path]);
        $this->get(route('maintenance-finding-evidences.show', $findingEvidence))->assertOk();
        $this->get(route('maintenance-finding-evidences.thumbnail', $findingEvidence))->assertOk();
    }
}
