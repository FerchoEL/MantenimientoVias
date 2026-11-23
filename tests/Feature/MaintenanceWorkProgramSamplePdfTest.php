<?php

namespace Tests\Feature;

use App\Filament\Resources\MaintenanceServices\Pages\ViewMaintenanceService;
use App\MaintenanceServiceStatus;
use App\MaintenanceWorkProgramStatus;
use App\Models\MaintenanceActivityConcept;
use App\Models\MaintenanceService;
use App\Models\MaintenanceServiceSupervisor;
use App\Models\MaintenanceUnit;
use App\Models\MaintenanceWorkProgram;
use App\Models\MaintenanceWorkProgramEvent;
use App\Models\MaintenanceWorkProgramItem;
use App\Models\User;
use App\Reports\MaintenanceWorkProgramHistoryPdf;
use App\Reports\MaintenanceWorkProgramSamplePdf;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\DatabaseTestCase;

class MaintenanceWorkProgramSamplePdfTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function login(string $role = 'Administrador'): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->actingAs($user);

        return $user;
    }

    private function service(): MaintenanceService
    {
        return MaintenanceService::factory()->create(['status' => MaintenanceServiceStatus::Active]);
    }

    private function program(MaintenanceService $service, User $actor, MaintenanceWorkProgramStatus $status = MaintenanceWorkProgramStatus::Draft): MaintenanceWorkProgram
    {
        return MaintenanceWorkProgram::query()->create([
            'maintenance_service_id' => $service->id,
            'status' => $status,
            'revision' => $status === MaintenanceWorkProgramStatus::Draft ? 0 : 3,
            'activated_by' => $status === MaintenanceWorkProgramStatus::Draft ? null : $actor->id,
            'activated_at' => $status === MaintenanceWorkProgramStatus::Draft ? null : now(),
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function item(MaintenanceService $service, User $actor, array $attributes = []): MaintenanceWorkProgramItem
    {
        $defaults = [
            'maintenance_activity_concept_id' => $attributes['maintenance_activity_concept_id'] ?? MaintenanceActivityConcept::factory()->create(['code' => 'AL-001', 'name' => 'Alineación de vía'])->id,
            'maintenance_unit_id' => $attributes['maintenance_unit_id'] ?? MaintenanceUnit::factory()->create(['symbol' => 'm²'])->id,
            'quantity' => '250.00',
            'sort_order' => 4,
            'notes' => 'Actividad prevista para el turno nocturno.',
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ];

        return MaintenanceWorkProgramItem::factory()->for($service, 'service')->create(array_merge($defaults, $attributes));
    }

    public function test_authorized_user_downloads_a_valid_pdf_without_writing_operational_data(): void
    {
        $actor = $this->login();
        $service = $this->service();
        $this->program($service, $actor, MaintenanceWorkProgramStatus::Active);
        $this->item($service, $actor);
        $before = [
            'programs' => MaintenanceWorkProgram::query()->count(),
            'items' => MaintenanceWorkProgramItem::query()->count(),
            'events' => MaintenanceWorkProgramEvent::query()->count(),
        ];

        $response = $this->get(route('maintenance-services.work-program.sample-pdf', $service));

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString("programa-trabajo-servicio-{$service->id}-rev-3.pdf", $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertSame($before['programs'], MaintenanceWorkProgram::query()->count());
        $this->assertSame($before['items'], MaintenanceWorkProgramItem::query()->count());
        $this->assertSame($before['events'], MaintenanceWorkProgramEvent::query()->count());

        $this->get(route('maintenance-services.work-program.history-pdf', $service))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_document_uses_service_program_and_historical_data_without_presenting_them_as_execution(): void
    {
        $actor = $this->login();
        $service = $this->service();
        $program = $this->program($service, $actor, MaintenanceWorkProgramStatus::Active);
        $cancelled = $this->item($service, $actor, [
            'status' => 'cancelled',
            'cancellation_reason' => 'Cambio de prioridad del cliente.',
            'cancelled_by' => $actor->id,
            'cancelled_at' => now(),
        ]);
        MaintenanceWorkProgramEvent::query()->create([
            'maintenance_work_program_id' => $program->id,
            'maintenance_work_program_item_id' => $cancelled->id,
            'operation' => 'item_cancelled',
            'revision' => 3,
            'reason' => 'Cambio de prioridad del cliente.',
            'created_by' => $actor->id,
        ]);

        $html = app(MaintenanceWorkProgramSamplePdf::class)->view($service)->render();

        $this->assertStringContainsString(e($service->plant->client->name, false), $html);
        $this->assertStringContainsString($service->plant->name, $html);
        $this->assertStringContainsString($service->name, $html);
        $this->assertStringContainsString('AL-001', $html);
        $this->assertStringContainsString('250.00', $html);
        $this->assertStringContainsString('m²', $html);
        $this->assertStringContainsString('Cancelada', $html);
        $this->assertStringNotContainsString('HISTORIAL DE MODIFICACIONES', $html);
        $this->assertStringContainsString('No certifica actividades ejecutadas', $html);

        $history = app(MaintenanceWorkProgramHistoryPdf::class)->view($service)->render();
        $this->assertStringContainsString('HISTORIAL DE MODIFICACIONES', $history);
        $this->assertStringContainsString('Cancelación', $history);
        $this->assertStringContainsString('Cambio de prioridad del cliente.', $history);
    }

    public function test_draft_and_completed_programs_and_services_without_a_program_generate_a_valid_document(): void
    {
        $actor = $this->login();
        $draftService = $this->service();
        $this->program($draftService, $actor);
        $completedService = $this->service();
        $this->program($completedService, $actor, MaintenanceWorkProgramStatus::Completed);
        $emptyService = $this->service();

        foreach ([$draftService, $completedService, $emptyService] as $service) {
            $response = $this->get(route('maintenance-services.work-program.sample-pdf', $service));

            $response->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $response->getContent());
        }

        $html = app(MaintenanceWorkProgramSamplePdf::class)->view($emptyService)->render();
        $this->assertStringContainsString('Este servicio no tiene partidas programadas.', $html);
        $this->assertStringContainsString('Borrador', $html);
    }

    public function test_supervisor_needs_a_current_service_assignment_and_program_permission_to_download(): void
    {
        $supervisor = $this->login('Supervisor');
        $assigned = $this->service();
        $unassigned = $this->service();
        MaintenanceServiceSupervisor::factory()->forSupervisor($supervisor)->for($assigned, 'service')->create();

        $this->get(route('maintenance-services.work-program.sample-pdf', $assigned))->assertOk();
        $this->get(route('maintenance-services.work-program.sample-pdf', $unassigned))->assertForbidden();
    }

    public function test_filament_exposes_the_download_action_only_for_an_authorized_service(): void
    {
        $supervisor = $this->login('Supervisor');
        $service = $this->service();
        MaintenanceServiceSupervisor::factory()->forSupervisor($supervisor)->for($service, 'service')->create();

        Livewire::test(ViewMaintenanceService::class, ['record' => $service->id])
            ->assertActionVisible('workProgramSamplePdf')
            ->assertActionHasUrl('workProgramSamplePdf', route('maintenance-services.work-program.sample-pdf', $service));
    }

    public function test_long_program_creates_multiple_pdf_pages(): void
    {
        $actor = $this->login();
        $service = $this->service();
        $this->program($service, $actor);
        $concept = MaintenanceActivityConcept::factory()->create(['code' => 'LG-001', 'name' => str_repeat('Actividad programada de mantenimiento ', 2)]);
        $unit = MaintenanceUnit::factory()->create(['symbol' => 'm']);

        for ($order = 1; $order <= 55; $order++) {
            $this->item($service, $actor, [
                'maintenance_activity_concept_id' => $concept->id,
                'maintenance_unit_id' => $unit->id,
                'sort_order' => $order,
                'notes' => str_repeat('Observación programada para comprobar el salto de página. ', 3),
            ]);
        }

        $response = $this->get(route('maintenance-services.work-program.sample-pdf', $service));

        $response->assertOk();
        $this->assertGreaterThanOrEqual(2, preg_match_all('/\/Type\s*\/Page\b/', $response->getContent()));
    }
}
