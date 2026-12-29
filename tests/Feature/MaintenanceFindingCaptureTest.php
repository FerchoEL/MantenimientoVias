<?php

namespace Tests\Feature;

use App\Filament\Resources\MaintenanceServices\Pages\ViewMaintenanceService;
use App\Filament\Resources\MaintenanceServices\RelationManagers\FindingsRelationManager;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ViewMaintenanceService as SupervisorViewMaintenanceService;
use App\MaintenanceFindingCapture;
use App\MaintenancePeriodStatus;
use App\MaintenanceServiceStatus;
use App\Models\MaintenanceFinding;
use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\MaintenanceServiceSupervisor;
use App\Models\Track;
use App\Models\TrackSection;
use App\Models\TrackSwitch;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\DatabaseTestCase;

class MaintenanceFindingCaptureTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00', config('app.timezone')));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_authorized_administrator_creates_an_unlocated_finding_without_changing_the_period(): void
    {
        $administrator = $this->user('Administrador');
        [$service, $period] = $this->context();

        $finding = $this->capture($administrator, $service, $period, [
            'description' => '  Se detectó desgaste localizado.  ',
            'created_by' => $this->user('Supervisor')->id,
            'resolved_at' => '2026-12-10 10:00:00',
            'resolved_by' => $administrator->id,
        ]);

        $this->assertSame($service->id, $finding->maintenance_service_id);
        $this->assertSame($period->id, $finding->maintenance_period_id);
        $this->assertSame('2026-12-10', $finding->detected_at->toDateString());
        $this->assertSame('Se detectó desgaste localizado.', $finding->description);
        $this->assertSame($administrator->id, $finding->created_by);
        $this->assertNull($finding->resolved_at);
        $this->assertNull($finding->resolved_by);
        $this->assertNull($finding->track_id);
        $this->assertNull($finding->track_section_id);
        $this->assertNull($finding->track_switch_id);
        $this->assertSame(MaintenancePeriodStatus::Open, $period->fresh()->status);
        $this->assertSame(1, $service->findings()->count());
    }

    public function test_capture_accepts_valid_track_section_or_track_switch_locations(): void
    {
        $administrator = $this->user('Administrador');
        [$service, $period] = $this->context();
        $track = Track::factory()->for($service->plant)->create();
        $section = TrackSection::factory()->for($track)->create();
        $switch = TrackSwitch::factory()->for($service->plant)->create();

        $byTrack = $this->capture($administrator, $service, $period, [
            'description' => 'Hallazgo sobre vía.',
            'track_id' => $track->id,
            'track_section_id' => $section->id,
        ]);
        $bySwitch = $this->capture($administrator, $service, $period, [
            'description' => 'Hallazgo sobre cambio.',
            'track_switch_id' => $switch->id,
        ]);

        $this->assertSame($track->id, $byTrack->track_id);
        $this->assertSame($section->id, $byTrack->track_section_id);
        $this->assertNull($byTrack->track_switch_id);
        $this->assertSame($switch->id, $bySwitch->track_switch_id);
        $this->assertNull($bySwitch->track_id);
        $this->assertNull($bySwitch->track_section_id);
    }

    public function test_capture_rejects_closed_or_foreign_periods_and_dates_outside_the_period(): void
    {
        $administrator = $this->user('Administrador');
        [$service, $period] = $this->context();
        $closed = MaintenancePeriod::factory()->for($service, 'service')->create([
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-09',
            'status' => MaintenancePeriodStatus::Closed,
        ]);
        [, $foreignPeriod] = $this->context();

        $period->update(['status' => MaintenancePeriodStatus::Submitted]);
        $this->expectValidation('maintenance_period_id', fn (): MaintenanceFinding => $this->capture($administrator, $service, $period, ['description' => 'Enviado.']));
        $period->update(['status' => MaintenancePeriodStatus::Open]);

        $this->expectValidation('maintenance_period_id', fn (): MaintenanceFinding => $this->capture($administrator, $service, $closed, ['description' => 'Cerrado.', 'detected_at' => '2026-12-09']));
        $this->expectValidation('maintenance_period_id', fn (): MaintenanceFinding => app(MaintenanceFindingCapture::class)->create($administrator, $service->id, [
            'maintenance_period_id' => $foreignPeriod->id,
            'detected_at' => '2026-12-10',
            'description' => 'Periodo ajeno.',
        ]));
        $this->expectValidation('detected_at', fn (): MaintenanceFinding => $this->capture($administrator, $service, $period, ['description' => 'Fuera de periodo.', 'detected_at' => '2026-11-30']));
        $this->assertDatabaseCount('maintenance_findings', 0);
    }

    public function test_capture_rejects_blank_or_future_descriptions_and_dates(): void
    {
        $administrator = $this->user('Administrador');
        [$service, $period] = $this->context();

        $this->expectValidation('description', fn (): MaintenanceFinding => $this->capture($administrator, $service, $period, ['description' => '   ']));
        $this->expectValidation('detected_at', fn (): MaintenanceFinding => $this->capture($administrator, $service, $period, ['description' => 'Fecha futura.', 'detected_at' => '2026-12-11']));
        $this->assertDatabaseCount('maintenance_findings', 0);
    }

    public function test_capture_rejects_manipulated_or_incompatible_locations(): void
    {
        $administrator = $this->user('Administrador');
        [$service, $period] = $this->context();
        $track = Track::factory()->for($service->plant)->create();
        $section = TrackSection::factory()->for($track)->create();
        $foreignTrack = Track::factory()->create();
        $foreignSection = TrackSection::factory()->for($foreignTrack)->create();
        $foreignSwitch = TrackSwitch::factory()->create();

        $this->expectValidation('track_section_id', fn (): MaintenanceFinding => $this->capture($administrator, $service, $period, ['description' => 'Tramo manipulado.', 'track_id' => $track->id, 'track_section_id' => $foreignSection->id]));
        $this->expectValidation('track_switch_id', fn (): MaintenanceFinding => $this->capture($administrator, $service, $period, ['description' => 'Cambio manipulado.', 'track_switch_id' => $foreignSwitch->id]));
        $this->expectValidation('track_switch_id', fn (): MaintenanceFinding => $this->capture($administrator, $service, $period, ['description' => 'Ubicaciones múltiples.', 'track_id' => $track->id, 'track_section_id' => $section->id, 'track_switch_id' => $foreignSwitch->id]));
        $this->expectValidation('track_section_id', fn (): MaintenanceFinding => $this->capture($administrator, $service, $period, ['description' => 'Vía sin tramo.', 'track_id' => $track->id]));
        $this->assertDatabaseCount('maintenance_findings', 0);
    }

    public function test_assigned_supervisor_can_capture_but_foreign_supervisor_is_denied(): void
    {
        $assigned = $this->user('Supervisor');
        $foreign = $this->user('Supervisor');
        [$service, $period] = $this->context();
        MaintenanceServiceSupervisor::factory()->forSupervisor($assigned)->for($service, 'service')->create([
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-15',
        ]);

        $finding = $this->capture($assigned, $service, $period, ['description' => 'Hallazgo del Supervisor.']);

        $this->assertSame($assigned->id, $finding->created_by);
        $this->expectException(AuthorizationException::class);
        $this->capture($foreign, $service, $period, ['description' => 'Hallazgo ajeno.']);
    }

    public function test_administrator_and_manager_can_create_findings_in_an_authorized_service(): void
    {
        foreach (['Administrador', 'Jefe de supervisores'] as $role) {
            $actor = $this->user($role);
            [$service, $period] = $this->context();

            $finding = $this->capture($actor, $service, $period, [
                'description' => "Hallazgo de {$role}.",
            ]);

            $this->assertSame($actor->id, $finding->created_by);
        }
    }

    public function test_relation_manager_creates_and_lists_a_finding_in_the_authorized_service(): void
    {
        $administrator = $this->user('Administrador');
        [$service, $period] = $this->context();
        $this->actingAs($administrator);

        Livewire::test(FindingsRelationManager::class, ['ownerRecord' => $service, 'pageClass' => ViewMaintenanceService::class])
            ->callAction(TestAction::make(CreateAction::class)->table(), [
                'maintenance_period_id' => $period->id,
                'detected_at' => '2026-12-10',
                'description' => 'Hallazgo creado desde el formulario.',
            ])
            ->assertHasNoFormErrors();
        $finding = $service->findings()->sole();

        Livewire::test(FindingsRelationManager::class, ['ownerRecord' => $service, 'pageClass' => ViewMaintenanceService::class])
            ->assertCanSeeTableRecords([$finding])
            ->assertTableActionDoesNotExist('delete')
            ->assertTableActionDoesNotExist('edit');
        $this->assertSame($administrator->id, $finding->created_by);
    }

    public function test_supervisor_relation_manager_is_limited_to_assigned_service(): void
    {
        $supervisor = $this->user('Supervisor');
        [$service, $period] = $this->context();
        [$foreignService] = $this->context();
        MaintenanceServiceSupervisor::factory()->forSupervisor($supervisor)->for($service, 'service')->create([
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-15',
        ]);
        $this->actingAs($supervisor);
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));

        Livewire::test(FindingsRelationManager::class, ['ownerRecord' => $service, 'pageClass' => SupervisorViewMaintenanceService::class])
            ->assertOk()
            ->callAction(TestAction::make(CreateAction::class)->table(), [
                'maintenance_period_id' => $period->id,
                'detected_at' => '2026-12-10',
                'description' => 'Hallazgo autorizado.',
            ])
            ->assertHasNoFormErrors();
        Livewire::test(FindingsRelationManager::class, ['ownerRecord' => $foreignService, 'pageClass' => SupervisorViewMaintenanceService::class])
            ->assertForbidden();
        $this->assertSame($supervisor->id, $service->findings()->sole()->created_by);
    }

    public function test_assigned_supervisor_resolves_a_prior_period_finding_without_rewriting_its_history(): void
    {
        $supervisor = $this->user('Supervisor');
        [$service, $period] = $this->context();
        MaintenanceServiceSupervisor::factory()->forSupervisor($supervisor)->for($service, 'service')->create([
            'start_date' => '2026-12-01', 'end_date' => '2026-12-31',
        ]);
        $finding = $this->capture($supervisor, $service, $period, ['description' => 'Riel desgastado.']);
        $originalCreatedAt = $finding->created_at->toDateTimeString();
        $period->update(['status' => MaintenancePeriodStatus::Submitted]);
        $nextPeriod = MaintenancePeriod::factory()->for($service, 'service')->create([
            'start_date' => '2026-12-16', 'end_date' => '2026-12-30', 'status' => MaintenancePeriodStatus::Open,
        ]);
        $this->travelTo(Carbon::parse('2026-12-20 12:00:00', config('app.timezone')));
        $this->actingAs($supervisor);
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));

        $manager = Livewire::test(FindingsRelationManager::class, ['ownerRecord' => $service, 'pageClass' => SupervisorViewMaintenanceService::class]);
        $manager->filterTable('follow_up', 'pending')->assertCanSeeTableRecords([$finding])
            ->callAction(TestAction::make('resolveFinding')->table($finding))->assertHasNoActionErrors();

        $finding->refresh();
        $this->assertSame($period->id, $finding->maintenance_period_id);
        $this->assertSame('2026-12-10', $finding->detected_at->toDateString());
        $this->assertSame('Riel desgastado.', $finding->description);
        $this->assertSame($originalCreatedAt, $finding->created_at->toDateTimeString());
        $this->assertSame('2026-12-20 12:00:00', $finding->resolved_at->toDateTimeString());
        $this->assertSame($supervisor->id, $finding->resolved_by);
        $this->assertSame(1, $service->findings()->whereBetween('resolved_at', [
            $nextPeriod->start_date->copy()->startOfDay(), $nextPeriod->end_date->copy()->endOfDay(),
        ])->count());
        $this->assertSame(1, $service->findings()->count());
        $this->assertSame(0, $nextPeriod->findings()->count());
        $this->assertSame(0, $service->activities()->count());
        $this->assertSame(0, $service->inventoryMovements()->count());
        $manager->resetTableFilters()->filterTable('follow_up', 'resolved')->assertCanSeeTableRecords([$finding]);
        $this->expectValidation('finding', fn (): MaintenanceFinding => app(MaintenanceFindingCapture::class)->resolve($supervisor, $service->id, $finding->id));
    }

    public function test_resolution_reauthorizes_and_requires_a_current_open_period(): void
    {
        $assigned = $this->user('Supervisor');
        $foreign = $this->user('Supervisor');
        [$service, $period] = $this->context();
        MaintenanceServiceSupervisor::factory()->forSupervisor($assigned)->for($service, 'service')->create([
            'start_date' => '2026-12-01', 'end_date' => '2026-12-31',
        ]);
        $finding = $this->capture($assigned, $service, $period, []);
        $this->assertNull($finding->resolved_at);

        try {
            app(MaintenanceFindingCapture::class)->resolve($foreign, $service->id, $finding->id);
            $this->fail('Un Supervisor ajeno no debe atender el hallazgo.');
        } catch (AuthorizationException) {
            $this->assertNull($finding->fresh()->resolved_at);
        }

        $period->update(['status' => MaintenancePeriodStatus::Closed]);
        $this->expectValidation('finding', fn (): MaintenanceFinding => app(MaintenanceFindingCapture::class)->resolve($assigned, $service->id, $finding->id));
        $this->assertNull($finding->fresh()->resolved_by);
    }

    public function test_administrator_and_manager_can_resolve_but_cannot_use_a_foreign_service_context(): void
    {
        foreach (['Administrador', 'Jefe de supervisores'] as $role) {
            $actor = $this->user($role);
            [$service, $period] = $this->context();
            [$otherService] = $this->context();
            $finding = $this->capture($actor, $service, $period, []);

            try {
                app(MaintenanceFindingCapture::class)->resolve($actor, $otherService->id, $finding->id);
                $this->fail('Un hallazgo no debe atenderse desde otro Servicio.');
            } catch (ModelNotFoundException) {
                $this->assertNull($finding->fresh()->resolved_at);
            }

            $resolved = app(MaintenanceFindingCapture::class)->resolve($actor, $service->id, $finding->id);
            $this->assertSame($actor->id, $resolved->resolved_by);
            $this->assertSame($period->id, $resolved->maintenance_period_id);
        }
    }

    /** @return array{MaintenanceService, MaintenancePeriod} */
    private function context(): array
    {
        $service = MaintenanceService::factory()->create(['status' => MaintenanceServiceStatus::Active]);
        $period = MaintenancePeriod::factory()->for($service, 'service')->create([
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-15',
            'status' => MaintenancePeriodStatus::Open,
        ]);

        return [$service, $period];
    }

    /** @param array<string, mixed> $data */
    private function capture(User $actor, MaintenanceService $service, MaintenancePeriod $period, array $data): MaintenanceFinding
    {
        return app(MaintenanceFindingCapture::class)->create($actor, $service->id, [
            'maintenance_period_id' => $period->id,
            'detected_at' => '2026-12-10',
            'description' => 'Hallazgo de prueba.',
            ...$data,
        ]);
    }

    private function user(string $role): User
    {
        return User::factory()->create()->assignRole($role);
    }

    /** @param \Closure(): MaintenanceFinding $callback */
    private function expectValidation(string $field, \Closure $callback): void
    {
        try {
            $callback();
            $this->fail('The capture accepted invalid finding data.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }
}
