<?php

namespace Tests\Feature;

use App\Filament\Resources\MaintenanceServices\RelationManagers\ActivitiesRelationManager;
use App\Filament\Resources\MaintenanceServices\RelationManagers\WorkProgramItemsRelationManager;
use App\Filament\Supervisor\Pages\SupervisorDashboard;
use App\Filament\Supervisor\Resources\MaintenanceServices\MaintenanceServiceResource;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ListHistoricalMaintenanceServices;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ListMaintenanceServices;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ViewMaintenanceService;
use App\MaintenanceServiceStatus;
use App\Models\MaintenanceActivity;
use App\Models\MaintenanceService;
use App\Models\MaintenanceServiceSupervisor;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Livewire\Livewire;
use Tests\DatabaseTestCase;

class SupervisorPanelTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_panel_access_is_separated_by_operational_role(): void
    {
        $supervisor = $this->user('Supervisor');
        $administrator = $this->user('Administrador');
        $manager = $this->user('Jefe de supervisores');

        $this->actingAs($supervisor)->get(route('filament.supervisor.pages.supervisor-dashboard'))
            ->assertOk()
            ->assertSee(Vite::asset('resources/css/filament/supervisor/theme.css'), false);
        $this->actingAs($supervisor)->get(route('filament.admin.pages.dashboard'))->assertForbidden();
        $this->actingAs($administrator)->get(route('filament.admin.pages.dashboard'))->assertOk();
        $this->actingAs($administrator)->get(route('filament.supervisor.pages.supervisor-dashboard'))->assertForbidden();
        $this->actingAs($manager)->get(route('filament.admin.pages.dashboard'))->assertOk();
        $this->actingAs($manager)->get(route('filament.supervisor.pages.supervisor-dashboard'))->assertForbidden();
    }

    public function test_supervisor_only_sees_assigned_active_services_and_its_history(): void
    {
        $supervisor = $this->user('Supervisor');
        $this->actingAs($supervisor);
        $active = MaintenanceService::factory()->create(['status' => MaintenanceServiceStatus::Active]);
        $completed = MaintenanceService::factory()->create(['status' => MaintenanceServiceStatus::Completed]);
        $foreign = MaintenanceService::factory()->create(['status' => MaintenanceServiceStatus::Active]);
        MaintenanceServiceSupervisor::factory()->forSupervisor($supervisor)->for($active, 'service')->create();
        MaintenanceServiceSupervisor::factory()->forSupervisor($supervisor)->for($completed, 'service')->create();
        MaintenanceActivity::factory()->for($completed, 'service')->for($supervisor, 'responsible')->create();
        $this->useSupervisorPanel();

        Livewire::test(SupervisorDashboard::class)
            ->assertSee($active->name)
            ->assertSee($active->plant->client->name)
            ->assertSee($active->plant->name)
            ->assertSee($active->status->getLabel())
            ->assertSeeHtml('data-testid="supervisor-service-card"')
            ->assertSeeHtml('href="'.e(MaintenanceServiceResource::getActivitiesCaptureUrl($active)).'"')
            ->assertDontSee($foreign->name)
            ->assertSee('Registrar actividad');
        Livewire::test(ListMaintenanceServices::class)
            ->assertCanSeeTableRecords([$active])
            ->assertCanNotSeeTableRecords([$completed, $foreign]);
        Livewire::test(ListHistoricalMaintenanceServices::class)
            ->assertCanSeeTableRecords([$active, $completed])
            ->assertCanNotSeeTableRecords([$foreign]);
        $this->get(MaintenanceServiceResource::getUrl('view', ['record' => $completed, 'relation' => 'actividades']))
            ->assertOk()
            ->assertSeeLivewire(ActivitiesRelationManager::class);
        $this->get(MaintenanceServiceResource::getUrl('view', ['record' => $foreign]))->assertNotFound();
    }

    public function test_supervisor_without_an_operable_service_gets_a_clear_empty_state(): void
    {
        $supervisor = $this->user('Supervisor');
        $this->actingAs($supervisor);
        $this->useSupervisorPanel();

        Livewire::test(SupervisorDashboard::class)
            ->assertSee('No tienes Servicios activos asignados para registrar actividades.');
        Livewire::test(ListMaintenanceServices::class)->assertCanNotSeeTableRecords(MaintenanceService::query()->get());
    }

    public function test_history_uses_the_static_route_and_only_lists_authorized_services(): void
    {
        $supervisor = $this->user('Supervisor');
        $authorized = MaintenanceService::factory()->create(['status' => MaintenanceServiceStatus::Completed]);
        $foreign = MaintenanceService::factory()->create(['status' => MaintenanceServiceStatus::Completed]);
        MaintenanceServiceSupervisor::factory()->forSupervisor($supervisor)->for($authorized, 'service')->create();
        $this->actingAs($supervisor);
        $historyUrl = MaintenanceServiceResource::getUrl('history', panel: 'supervisor');
        $matchedRoute = app('router')->getRoutes()->match(Request::create($historyUrl));

        $this->assertSame('filament.supervisor.resources.maintenance-services.history', $matchedRoute->getName());
        $this->assertSame([], $matchedRoute->parameters());
        $this->get($historyUrl)
            ->assertOk()
            ->assertSee($authorized->name)
            ->assertDontSee($foreign->name);
    }

    public function test_supervisor_can_consult_the_program_without_program_management_actions(): void
    {
        $supervisor = $this->user('Supervisor');
        $service = MaintenanceService::factory()->create(['status' => MaintenanceServiceStatus::Active]);
        MaintenanceServiceSupervisor::factory()->forSupervisor($supervisor)->for($service, 'service')->create();
        $this->actingAs($supervisor);
        $this->useSupervisorPanel();

        Livewire::test(ViewMaintenanceService::class, ['record' => $service->id])
            ->assertSeeLivewire(WorkProgramItemsRelationManager::class)
            ->assertActionVisible('workProgram');
    }

    private function useSupervisorPanel(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));
    }

    private function user(string $role): User
    {
        return User::factory()->create()->assignRole($role);
    }
}
