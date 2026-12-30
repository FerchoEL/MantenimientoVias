<?php

namespace Tests\Feature;

use App\Filament\Resources\MaintenanceServices\Pages\ViewMaintenanceService;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ViewMaintenanceService as SupervisorViewMaintenanceService;
use App\MaintenancePeriodLifecycle;
use App\MaintenancePeriodStatus;
use App\MaintenanceServiceStatus;
use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\MaintenanceServiceSupervisor;
use App\Models\MaintenanceWorkProgram;
use App\Models\User;
use App\ReportFrequency;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\DatabaseTestCase;

class MaintenancePeriodLifecycleTest extends DatabaseTestCase
{
    public static function assistedRanges(): array
    {
        return [
            'weekly' => [ReportFrequency::Weekly, '2027-01-31', null, ['2027-01-31', '2027-02-06'], ['2027-02-07', '2027-02-13']],
            'biweekly' => [ReportFrequency::Biweekly, '2027-01-31', null, ['2027-01-31', '2027-02-14'], ['2027-02-15', '2027-03-01']],
            'monthly anniversary' => [ReportFrequency::Monthly, '2027-01-31', null, ['2027-01-31', '2027-02-27'], ['2027-02-28', '2027-03-30']],
            'weekly final partial' => [ReportFrequency::Weekly, '2027-01-31', '2027-02-10', ['2027-01-31', '2027-02-06'], ['2027-02-07', '2027-02-10']],
        ];
    }

    #[DataProvider('assistedRanges')]
    public function test_assisted_ranges_reuse_periodicity_without_writing(ReportFrequency $frequency, string $start, ?string $end, array $first, array $second): void
    {
        $actor = $this->manager();
        $service = $this->service(['start_date' => $start, 'end_date' => $end, 'report_frequency' => $frequency]);
        $lifecycle = app(MaintenancePeriodLifecycle::class);
        $suggestion = $lifecycle->suggestNextDates($service);
        $this->assertSame(['start_date' => $first[0], 'end_date' => $first[1]], $suggestion);
        $this->assertSame(0, $service->periods()->count());
        $period = $lifecycle->open($actor, $service->id, $suggestion);
        $original = $period->fresh()->getAttributes();
        $next = $lifecycle->suggestNextDates($service);
        $this->assertSame(['start_date' => $second[0], 'end_date' => $second[1]], $next);
        $lifecycle->open($actor, $service->id, $next);
        $this->assertSame($original, $period->fresh()->getAttributes());
        if ($end !== null) {
            $this->assertNull($lifecycle->suggestNextDates($service));
        }
    }

    public function test_assisted_open_rejects_stale_and_manipulated_ranges_and_preserves_history(): void
    {
        $actor = $this->manager();
        $service = $this->service();
        $lifecycle = app(MaintenancePeriodLifecycle::class);
        $suggestion = $lifecycle->suggestNextDates($service);
        $this->assertRejected(fn () => $lifecycle->open($actor, $service->id, ['start_date' => '2026-11-05', 'end_date' => '2026-11-12']), 'end_date');
        $period = $lifecycle->open($actor, $service->id, $suggestion);
        $original = $period->fresh()->getAttributes();
        $this->assertRejected(fn () => $lifecycle->open($actor, $service->id, $suggestion), 'dates');
        $this->assertSame(1, $service->periods()->count());
        $this->assertSame($original, $period->fresh()->getAttributes());
        $this->assertRejected(fn () => $period->update(['end_date' => '2026-11-12']), 'dates');
    }

    public function test_assisted_open_is_available_on_the_admin_service_page_and_none_accepts_manual_dates(): void
    {
        $actor = $this->manager('Jefe de supervisores');
        $service = $this->service();
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ViewMaintenanceService::class, ['record' => $service->id])
            ->assertActionVisible('openPeriod')
            ->mountAction('openPeriod')
            ->assertActionDataSet(['start_date' => '2026-11-05', 'end_date' => '2026-11-11'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertSee('05/11/2026');
        $this->assertSame(1, $service->periods()->count());

        $manual = $this->service(['report_frequency' => ReportFrequency::None]);
        $this->assertNull(app(MaintenancePeriodLifecycle::class)->suggestNextDates($manual));
        Livewire::test(ViewMaintenanceService::class, ['record' => $manual->id])
            ->callAction('openPeriod', ['start_date' => '2026-11-07', 'end_date' => '2026-11-09'])
            ->assertHasNoActionErrors();
        $this->assertSame('2026-11-07', $manual->periods()->sole()->start_date->toDateString());
    }

    public function test_assisted_modal_rejects_stale_and_manipulated_dates(): void
    {
        $actor = $this->manager();
        $service = $this->service();
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $modal = Livewire::test(ViewMaintenanceService::class, ['record' => $service->id])->mountAction('openPeriod');
        $suggestion = app(MaintenancePeriodLifecycle::class)->suggestNextDates($service);
        app(MaintenancePeriodLifecycle::class)->open($actor, $service->id, $suggestion);
        $modal->callMountedAction()->assertNotified();
        $this->assertSame(1, $service->periods()->count());

        Livewire::test(ViewMaintenanceService::class, ['record' => $service->id])
            ->callAction('openPeriod', ['start_date' => '2026-11-12', 'end_date' => '2026-11-25'])
            ->assertNotified();
        $this->assertSame(1, $service->periods()->count());
    }

    public function test_inconsistent_period_history_has_no_suggested_range_and_cannot_be_extended(): void
    {
        $actor = $this->manager();
        $service = $this->service();
        MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-11-05', 'end_date' => '2026-11-11']);
        MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-11-19', 'end_date' => '2026-11-25']);
        $this->assertNull(app(MaintenancePeriodLifecycle::class)->suggestNextDates($service));
        $this->assertRejected(fn () => $this->open($actor, $service, '2026-11-26', '2026-12-02'), 'end_date');
        $this->assertSame(2, $service->periods()->count());
    }

    public function test_none_service_cannot_submit_and_the_action_is_hidden_without_changing_the_period(): void
    {
        $actor = $this->manager('Supervisor');
        $service = $this->service(['report_frequency' => ReportFrequency::None]);
        MaintenanceServiceSupervisor::factory()->forSupervisor($actor)->for($service, 'service')->create(['start_date' => now()->subDay(), 'end_date' => null]);
        $period = MaintenancePeriod::factory()->for($service, 'service')->create();
        $original = $period->fresh()->getAttributes();

        $this->assertRejected(fn () => app(MaintenancePeriodLifecycle::class)->submit($actor, $service->id, $period->id), 'period');
        $this->assertSame($original, $period->fresh()->getAttributes());

        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));
        Livewire::test(SupervisorViewMaintenanceService::class, ['record' => $service->id])->assertActionHidden('submitPeriod');
    }

    public function test_submission_uses_the_configured_local_date_and_allows_the_final_day(): void
    {
        config(['app.timezone' => 'America/Los_Angeles']);
        $this->travelTo(CarbonImmutable::parse('2026-12-28 07:59:00', 'UTC'));
        $actor = $this->manager();
        $service = $this->service();
        $period = MaintenancePeriod::factory()->for($service, 'service')->create(['end_date' => '2026-12-28']);
        $original = $period->fresh()->getAttributes();

        $this->assertRejected(fn () => app(MaintenancePeriodLifecycle::class)->submit($actor, $service->id, $period->id), 'period');
        $this->assertSame($original, $period->fresh()->getAttributes());
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ViewMaintenanceService::class, ['record' => $service->id])->assertActionHidden('submitPeriod');

        $this->travelTo(CarbonImmutable::parse('2026-12-28 08:00:00', 'UTC'));
        Livewire::test(ViewMaintenanceService::class, ['record' => $service->id])->assertActionVisible('submitPeriod');
        $submitted = app(MaintenancePeriodLifecycle::class)->submit($actor, $service->id, $period->id);
        $this->assertSame(MaintenancePeriodStatus::Submitted, $submitted->status);
        $this->assertSame('2026-12-28', $submitted->submitted_at->toDateString());
    }

    public function test_service_page_displays_the_dates_and_status_of_each_period(): void
    {
        $actor = $this->manager();
        $service = $this->service();
        MaintenancePeriod::factory()->for($service, 'service')->create();
        MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-11-12', 'end_date' => '2026-11-18', 'status' => MaintenancePeriodStatus::Submitted]);
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ViewMaintenanceService::class, ['record' => $service->id])
            ->assertSee('05/11/2026')
            ->assertSee('11/11/2026')
            ->assertSee('Abierto')
            ->assertSee('12/11/2026')
            ->assertSee('18/11/2026')
            ->assertSee('En revisión');
    }

    public function test_assigned_supervisor_submits_once_without_materializing_inventory(): void
    {
        $actor = $this->manager('Supervisor');
        $service = $this->service();
        MaintenanceServiceSupervisor::factory()->forSupervisor($actor)->for($service, 'service')->create(['start_date' => now()->subDay(), 'end_date' => null]);
        $period = MaintenancePeriod::factory()->for($service, 'service')->create();
        $original = $period->getAttributes();

        $submitted = app(MaintenancePeriodLifecycle::class)->submit($actor, $service->id, $period->id)->refresh();
        $this->assertSame(MaintenancePeriodStatus::Submitted, $submitted->status);
        $this->assertSame($actor->id, $submitted->submitted_by);
        $this->assertNotNull($submitted->submitted_at);
        foreach (['maintenance_service_id', 'created_by', 'start_date', 'end_date', 'approved_at', 'closed_at'] as $field) {
            $this->assertSame($original[$field], $submitted->getAttributes()[$field]);
        }
        $this->assertDatabaseCount('maintenance_period_inventories', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertRejected(fn () => app(MaintenancePeriodLifecycle::class)->submit($actor, $service->id, $period->id), 'period');
        $this->assertSame($submitted->submitted_at->toDateTimeString(), $period->fresh()->submitted_at->toDateTimeString());
    }

    public function test_submission_rechecks_authorization_and_rejects_foreign_period(): void
    {
        $actor = $this->manager('Supervisor');
        $service = $this->service();
        $period = MaintenancePeriod::factory()->for($service, 'service')->create();
        try {
            app(MaintenancePeriodLifecycle::class)->submit($actor, $service->id, $period->id);
            $this->fail('A supervisor without an assignment was authorized.');
        } catch (AuthorizationException) {
            $this->assertSame(MaintenancePeriodStatus::Open, $period->fresh()->status);
        }
        MaintenanceServiceSupervisor::factory()->forSupervisor($actor)->for($service, 'service')->create(['start_date' => now()->subDay(), 'end_date' => null]);
        $foreign = MaintenancePeriod::factory()->for($this->service(), 'service')->create();
        try {
            app(MaintenancePeriodLifecycle::class)->submit($actor, $service->id, $foreign->id);
            $this->fail('A foreign period was accepted.');
        } catch (ModelNotFoundException) {
            $this->assertSame(MaintenancePeriodStatus::Open, $foreign->fresh()->status);
        }
        $actor->removeRole('Supervisor');
        $this->expectException(AuthorizationException::class);
        app(MaintenancePeriodLifecycle::class)->submit($actor, $service->id, $period->id);
    }

    public function test_submission_rejects_approved_and_closed_periods_and_rolls_back_on_failure(): void
    {
        $actor = $this->manager();
        $service = $this->service();
        foreach ([MaintenancePeriodStatus::Approved, MaintenancePeriodStatus::Closed] as $status) {
            $period = MaintenancePeriod::factory()->for($service, 'service')->create(['status' => $status]);
            $this->assertRejected(fn () => app(MaintenancePeriodLifecycle::class)->submit($actor, $service->id, $period->id), 'period');
        }
        $period = MaintenancePeriod::factory()->for($service, 'service')->create();
        Event::listen('eloquent.updated: '.MaintenancePeriod::class, fn () => throw new RuntimeException('Test rollback'));
        try {
            app(MaintenancePeriodLifecycle::class)->submit($actor, $service->id, $period->id);
            $this->fail('The simulated failure did not occur.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Test rollback', $exception->getMessage());
        }
        $this->assertSame(MaintenancePeriodStatus::Open, $period->fresh()->status);
        $this->assertNull($period->fresh()->submitted_at);
        $this->assertNull($period->fresh()->submitted_by);
    }

    public function test_supervisor_submits_from_the_existing_service_page(): void
    {
        $actor = $this->manager('Supervisor');
        $service = $this->service();
        MaintenanceServiceSupervisor::factory()->forSupervisor($actor)->for($service, 'service')->create(['start_date' => now()->subDay(), 'end_date' => null]);
        $period = MaintenancePeriod::factory()->for($service, 'service')->create();
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));
        Livewire::test(SupervisorViewMaintenanceService::class, ['record' => $service->id])
            ->assertActionVisible('submitPeriod')
            ->callAction('submitPeriod', ['period_id' => $period->id])
            ->assertHasNoActionErrors()
            ->assertSee('En revisión');
        $this->assertSame(MaintenancePeriodStatus::Submitted, $period->fresh()->status);
    }

    public function test_admin_and_chief_can_submit_with_existing_permissions(): void
    {
        foreach (['Administrador', 'Jefe de supervisores'] as $role) {
            $actor = $this->manager($role);
            $service = $this->service();
            $period = MaintenancePeriod::factory()->for($service, 'service')->create();
            app(MaintenancePeriodLifecycle::class)->submit($actor, $service->id, $period->id);
            $this->assertSame($actor->id, $period->fresh()->submitted_by);
        }
    }

    private function manager(string $role = 'Administrador'): User
    {
        $this->seed(RolePermissionSeeder::class);

        return User::factory()->create()->assignRole($role);
    }

    private function service(array $attributes = []): MaintenanceService
    {
        return MaintenanceService::factory()->create(['status' => MaintenanceServiceStatus::Active, ...$attributes]);
    }

    private function open(User $actor, MaintenanceService $service, string $start = '2026-11-05', string $end = '2026-11-11'): MaintenancePeriod
    {
        return app(MaintenancePeriodLifecycle::class)->open($actor, $service->id, ['start_date' => $start, 'end_date' => $end]);
    }

    public function test_open_sets_creator_and_open_status_and_ignores_injected_fields(): void
    {
        $actor = $this->manager();
        $service = $this->service();
        $period = app(MaintenancePeriodLifecycle::class)->open($actor, $service->id, [
            'start_date' => '2026-11-05', 'end_date' => '2026-11-11',
            'created_by' => 99999, 'status' => 'closed', 'closed_at' => now(), 'maintenance_service_id' => 99999,
        ])->refresh();
        $this->assertSame($actor->id, $period->created_by);
        $this->assertSame($service->id, $period->maintenance_service_id);
        $this->assertSame(MaintenancePeriodStatus::Open, $period->status);
        $this->assertNull($period->closed_at);
        $this->assertNull($period->approved_at);
        $this->assertNull($period->submitted_at);
        $this->assertDatabaseCount('maintenance_service_supervisors', 0);
    }

    public static function missingRecords(): array
    {
        return ['open' => ['open'], 'close' => ['close']];
    }

    #[DataProvider('missingRecords')]
    public function test_missing_record_is_rejected(string $operation): void
    {
        $actor = $this->manager();
        $this->expectException(ModelNotFoundException::class);
        app(MaintenancePeriodLifecycle::class)->{$operation}($actor, 99999, []);
    }

    public static function unavailableServices(): array
    {
        return ['planned' => [MaintenanceServiceStatus::Planned], 'completed' => [MaintenanceServiceStatus::Completed], 'cancelled' => [MaintenanceServiceStatus::Cancelled]];
    }

    #[DataProvider('unavailableServices')]
    public function test_open_requires_active_service(MaintenanceServiceStatus $status): void
    {
        $actor = $this->manager();
        $service = $this->service(['status' => $status]);
        $this->assertRejected(fn () => $this->open($actor, $service), 'service');
        $this->assertDatabaseCount('maintenance_periods', 0);
    }

    public function test_open_requires_active_client(): void
    {
        $actor = $this->manager();
        $service = $this->service();
        $service->plant->client->update(['active' => false]);
        $this->assertRejected(fn () => $this->open($actor, $service), 'service');
        $this->assertDatabaseCount('maintenance_periods', 0);
    }

    public static function invalidDates(): array
    {
        return [
            'missing start' => [null, '2026-11-11', 'start_date'],
            'missing end' => ['2026-11-05', null, 'end_date'],
            'invalid calendar' => ['2026-02-30', '2026-11-11', 'start_date'],
            'invalid format' => ['tomorrow', '2026-11-11', 'start_date'],
            'reversed' => ['2026-11-11', '2026-11-05', 'end_date'],
            'before service' => ['2026-11-04', '2026-11-11', 'dates'],
            'after service' => ['2026-11-05', '2027-01-01', 'dates'],
        ];
    }

    #[DataProvider('invalidDates')]
    public function test_open_rejects_invalid_dates(?string $start, ?string $end, string $field): void
    {
        $actor = $this->manager();
        $service = $this->service(['end_date' => '2026-12-31']);
        $this->assertRejected(fn () => app(MaintenancePeriodLifecycle::class)->open($actor, $service->id, ['start_date' => $start, 'end_date' => $end]), $field);
        $this->assertDatabaseCount('maintenance_periods', 0);
    }

    public static function overlaps(): array
    {
        return [
            'duplicate' => ['2026-11-10', '2026-11-20'],
            'touch start' => ['2026-11-05', '2026-11-10'],
            'touch end' => ['2026-11-20', '2026-11-25'],
            'contained' => ['2026-11-12', '2026-11-18'],
            'enclosing' => ['2026-11-05', '2026-11-25'],
        ];
    }

    #[DataProvider('overlaps')]
    public function test_overlap_is_inclusive_and_preserves_existing_period(string $start, string $end): void
    {
        $actor = $this->manager();
        $service = $this->service();
        $existing = MaintenancePeriod::factory()->for($service, 'service')->create([
            'start_date' => '2026-11-10',
            'end_date' => '2026-11-20',
        ])->refresh()->getAttributes();
        $this->assertRejected(fn () => $this->open($actor, $service, $start, $end), 'dates');
        $this->assertSame($existing, MaintenancePeriod::sole()->getAttributes());
    }

    public function test_none_preserves_manual_periods_with_gaps_and_variable_duration(): void
    {
        $actor = $this->manager('Jefe de supervisores');
        $service = $this->service(['report_frequency' => ReportFrequency::None, 'end_date' => '2026-12-31']);
        $first = $this->open($actor, $service, '2026-11-05', '2026-11-05');
        $next = $this->open($actor, $service, '2026-12-01', '2026-12-31');
        $this->assertNotSame($first->id, $next->id);
        $this->assertSame(2, $service->periods()->count());
    }

    public function test_weekly_periods_require_complete_cycles_and_allow_only_the_final_partial_period(): void
    {
        $actor = $this->manager();
        $service = $this->service(['report_frequency' => ReportFrequency::Weekly, 'end_date' => '2026-11-17']);

        $first = $this->open($actor, $service, '2026-11-05', '2026-11-11');
        $last = $this->open($actor, $service, '2026-11-12', '2026-11-17');

        $this->assertSame('2026-11-11', $first->end_date->toDateString());
        $this->assertSame('2026-11-12', $last->start_date->toDateString());
        $this->assertSame('2026-11-17', $last->end_date->toDateString());
    }

    public function test_biweekly_periods_require_complete_cycles_and_allow_only_the_final_partial_period(): void
    {
        $actor = $this->manager();
        $service = $this->service(['report_frequency' => ReportFrequency::Biweekly, 'end_date' => '2026-12-01']);

        $first = $this->open($actor, $service, '2026-11-05', '2026-11-19');
        $last = $this->open($actor, $service, '2026-11-20', '2026-12-01');

        $this->assertSame('2026-11-19', $first->end_date->toDateString());
        $this->assertSame('2026-11-20', $last->start_date->toDateString());
        $this->assertSame('2026-12-01', $last->end_date->toDateString());
    }

    public function test_monthly_periods_follow_the_service_anniversary_and_allow_the_final_partial_period(): void
    {
        $actor = $this->manager();
        $service = $this->service(['start_date' => '2026-05-15', 'end_date' => '2026-07-04', 'report_frequency' => ReportFrequency::Monthly]);

        $first = $this->open($actor, $service, '2026-05-15', '2026-06-14');
        $last = $this->open($actor, $service, '2026-06-15', '2026-07-04');

        $this->assertSame('2026-06-14', $first->end_date->toDateString());
        $this->assertSame('2026-06-15', $last->start_date->toDateString());
        $this->assertSame('2026-07-04', $last->end_date->toDateString());
    }

    public static function invalidScheduledPeriods(): array
    {
        return [
            'weekly short' => [ReportFrequency::Weekly, '2026-11-05', '2026-11-10', '2026-12-31', 'end_date'],
            'weekly gap' => [ReportFrequency::Weekly, '2026-11-06', '2026-11-12', '2026-12-31', 'start_date'],
            'monthly wrong anniversary' => [ReportFrequency::Monthly, '2026-11-05', '2026-12-03', '2026-12-31', 'end_date'],
        ];
    }

    #[DataProvider('invalidScheduledPeriods')]
    public function test_scheduled_periods_reject_incorrect_duration_or_continuity(
        ReportFrequency $frequency,
        string $start,
        string $end,
        string $serviceEnd,
        string $field,
    ): void {
        $actor = $this->manager();
        $service = $this->service(['report_frequency' => $frequency, 'end_date' => $serviceEnd]);

        $this->assertRejected(fn () => $this->open($actor, $service, $start, $end), $field);
        $this->assertDatabaseCount('maintenance_periods', 0);
    }

    public function test_open_uses_complete_cycles_for_a_service_without_an_end_date(): void
    {
        $actor = $this->manager();
        $service = $this->service(['report_frequency' => ReportFrequency::Weekly]);

        $this->open($actor, $service, '2026-11-05', '2026-11-11');
        $next = $this->open($actor, $service, '2026-11-12', '2026-11-18');

        $this->assertSame('2026-11-18', $next->end_date->toDateString());
    }

    public function test_capture_rejects_an_inconsistent_existing_period_sequence_without_creating_more_periods(): void
    {
        $actor = User::factory()->create();
        $service = $this->service(['report_frequency' => ReportFrequency::Weekly]);
        MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-11-05', 'end_date' => '2026-11-11']);
        MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-11-19', 'end_date' => '2026-11-25']);

        $this->assertRejected(
            fn () => app(MaintenancePeriodLifecycle::class)->findOrOpenForCapture($service, CarbonImmutable::parse('2026-11-12'), $actor),
            'execution_date',
        );
        $this->assertSame(2, $service->periods()->count());
    }

    public static function monthlyAnniversarySequences(): array
    {
        return [
            'day 29' => ['2027-01-29', [
                ['2027-01-29', '2027-02-27'],
                ['2027-02-28', '2027-03-28'],
                ['2027-03-29', '2027-04-28'],
            ]],
            'day 30' => ['2027-01-30', [
                ['2027-01-30', '2027-02-27'],
                ['2027-02-28', '2027-03-29'],
                ['2027-03-30', '2027-04-29'],
            ]],
            'day 31' => ['2027-01-31', [
                ['2027-01-31', '2027-02-27'],
                ['2027-02-28', '2027-03-30'],
                ['2027-03-31', '2027-04-29'],
                ['2027-04-30', '2027-05-30'],
                ['2027-05-31', '2027-06-29'],
            ]],
            'leap year day 31' => ['2028-01-31', [
                ['2028-01-31', '2028-02-28'],
                ['2028-02-29', '2028-03-30'],
                ['2028-03-31', '2028-04-29'],
            ]],
        ];
    }

    #[DataProvider('monthlyAnniversarySequences')]
    public function test_monthly_periods_preserve_the_original_anniversary_for_days_29_to_31(string $serviceStart, array $expectedPeriods): void
    {
        $actor = $this->manager();
        $service = $this->service(['start_date' => $serviceStart, 'report_frequency' => ReportFrequency::Monthly]);

        foreach ($expectedPeriods as [$start, $end]) {
            $period = $this->open($actor, $service, $start, $end);
            $this->assertSame($start, $period->start_date->toDateString());
            $this->assertSame($end, $period->end_date->toDateString());
        }

        $this->assertSame(count($expectedPeriods), $service->periods()->count());
    }

    public function test_monthly_period_allows_a_final_partial_cut_for_a_day_31_anniversary(): void
    {
        $actor = $this->manager();
        $service = $this->service([
            'start_date' => '2027-01-31',
            'end_date' => '2027-04-15',
            'report_frequency' => ReportFrequency::Monthly,
        ]);

        $this->open($actor, $service, '2027-01-31', '2027-02-27');
        $this->open($actor, $service, '2027-02-28', '2027-03-30');
        $last = $this->open($actor, $service, '2027-03-31', '2027-04-15');

        $this->assertSame('2027-04-15', $last->end_date->toDateString());
    }

    public function test_opening_periods_preserves_the_existing_service_and_work_program(): void
    {
        $actor = $this->manager();
        $service = $this->service(['end_date' => '2026-11-25']);
        $program = MaintenanceWorkProgram::query()->create(['maintenance_service_id' => $service->id]);

        $this->open($actor, $service, '2026-11-05', '2026-11-11');

        $this->assertModelExists($service);
        $this->assertModelExists($program);
        $this->assertSame($service->id, $program->fresh()->maintenance_service_id);
    }

    public function test_different_services_can_have_identical_dates(): void
    {
        $actor = $this->manager();
        $first = $this->open($actor, $this->service());
        $second = $this->open($actor, $this->service());
        $this->assertNotSame($first->maintenance_service_id, $second->maintenance_service_id);
        $this->assertDatabaseCount('maintenance_periods', 2);
    }

    public function test_biweekly_sequence_crosses_month_and_year_boundaries(): void
    {
        $actor = $this->manager();
        $service = $this->service(['start_date' => '2026-12-20', 'report_frequency' => ReportFrequency::Biweekly]);
        $first = $this->open($actor, $service, '2026-12-20', '2027-01-03');
        $next = $this->open($actor, $service, '2027-01-04', '2027-01-18');
        $this->assertSame('2027-01-03', $first->end_date->toDateString());
        $this->assertSame('2027-01-04', $next->start_date->toDateString());
        $this->assertSame(2, $service->periods()->count());
    }

    public static function invalidQuincenas(): array
    {
        return [
            'short' => ['2026-11-05', '2026-11-18', false, null, 'end_date'],
            'long' => ['2026-11-05', '2026-11-20', false, null, 'end_date'],
            'wrong anchor' => ['2026-11-06', '2026-11-20', false, null, 'start_date'],
            'skip first' => ['2026-11-20', '2026-12-04', false, null, 'start_date'],
            'gap' => ['2026-12-05', '2026-12-19', true, null, 'start_date'],
            'partial must end with service' => ['2026-11-20', '2026-11-29', true, '2026-11-30', 'end_date'],
        ];
    }

    #[DataProvider('invalidQuincenas')]
    public function test_biweekly_invalid_sequence_is_rejected(string $start, string $end, bool $previous, ?string $serviceEnd, string $field): void
    {
        $actor = $this->manager();
        $service = $this->service(['report_frequency' => ReportFrequency::Biweekly, 'end_date' => $serviceEnd]);
        if ($previous) {
            $this->open($actor, $service, '2026-11-05', '2026-11-19');
        }
        $this->assertRejected(fn () => $this->open($actor, $service, $start, $end), $field);
        $this->assertSame($previous ? 1 : 0, $service->periods()->count());
    }

    public static function closableServices(): array
    {
        $cases = [];
        foreach (MaintenanceServiceStatus::cases() as $status) {
            foreach ([true, false] as $active) {
                $cases[$status->value.($active ? ' active client' : ' inactive client')] = [$status, $active];
            }
        }

        return $cases;
    }

    #[DataProvider('closableServices')]
    public function test_close_approved_preserves_history_regardless_of_service_or_client_state(MaintenanceServiceStatus $status, bool $active): void
    {
        $actor = $this->manager();
        $service = $this->service(['status' => $status]);
        $period = MaintenancePeriod::factory()->for($service, 'service')->create(['status' => MaintenancePeriodStatus::Approved, 'approved_at' => '2026-11-10 10:00:00'])->refresh();
        $original = $period->getAttributes();
        $service->plant->client->update(['active' => $active]);
        $this->freezeTime();
        $closed = app(MaintenancePeriodLifecycle::class)->close($actor, $period->id)->refresh();
        $this->assertSame(MaintenancePeriodStatus::Closed, $closed->status);
        $this->assertSame(now()->toDateTimeString(), $closed->closed_at->toDateTimeString());
        foreach (['maintenance_service_id', 'created_by', 'start_date', 'end_date', 'submitted_at', 'approved_at', 'created_at'] as $field) {
            $this->assertSame($original[$field], $closed->getAttributes()[$field]);
        }
        $this->assertSame($status, $service->fresh()->status);
        $this->assertDatabaseCount('maintenance_service_supervisors', 0);
    }

    public static function unclosableStatuses(): array
    {
        return ['open' => [MaintenancePeriodStatus::Open], 'submitted' => [MaintenancePeriodStatus::Submitted], 'changes' => [MaintenancePeriodStatus::ChangesRequested], 'closed' => [MaintenancePeriodStatus::Closed]];
    }

    #[DataProvider('unclosableStatuses')]
    public function test_close_rejects_other_states_without_changing_history(MaintenancePeriodStatus $status): void
    {
        $actor = $this->manager();
        $period = MaintenancePeriod::factory()->create(['status' => $status])->refresh();
        $original = $period->getAttributes();
        $this->assertRejected(fn () => app(MaintenancePeriodLifecycle::class)->close($actor, $period->id), 'status');
        $this->assertSame($original, $period->fresh()->getAttributes());
    }

    public function test_duplicate_close_keeps_original_timestamp_and_stale_model_cannot_overwrite_closed_record(): void
    {
        $actor = $this->manager();
        $stale = MaintenancePeriod::factory()->create(['status' => MaintenancePeriodStatus::Approved]);
        $closed = app(MaintenancePeriodLifecycle::class)->close($actor, $stale->id)->refresh();
        $original = $closed->getAttributes();
        $this->travel(1)->day();
        $this->assertRejected(fn () => app(MaintenancePeriodLifecycle::class)->close($actor, $stale->id), 'status');
        $this->assertRejected(fn () => $stale->update(['end_date' => '2026-12-01']), 'period');
        $this->assertRejected(fn () => $closed->update(['status' => MaintenancePeriodStatus::Open]), 'period');
        $this->assertSame($original, $closed->fresh()->getAttributes());
    }

    public static function deniedAccess(): array
    {
        return [
            'supervisor no permission' => ['Supervisor', false, true],
            'supervisor no assignment' => ['Supervisor', true, false],
            'admin missing period permission' => ['Administrador', false, false],
        ];
    }

    #[DataProvider('deniedAccess')]
    public function test_open_and_close_require_permission_and_service_access(string $role, bool $permission, bool $assigned): void
    {
        $actor = $this->manager($role);
        $service = $this->service();
        if ($permission) {
            $actor->givePermissionTo('maintenance.period.manage');
        } else {
            $actor->roles->each(fn ($role) => $role->revokePermissionTo('maintenance.period.manage'));
        }
        if ($assigned) {
            MaintenanceServiceSupervisor::factory()->forSupervisor($actor)->for($service, 'service')->create(['start_date' => now()->subDay(), 'end_date' => null]);
        }
        $period = MaintenancePeriod::factory()->for($service, 'service')->create(['status' => MaintenancePeriodStatus::Approved]);
        foreach (['open', 'close'] as $operation) {
            try {
                app(MaintenancePeriodLifecycle::class)->{$operation}($actor, $operation === 'open' ? $service->id : $period->id, ['start_date' => '2026-12-01', 'end_date' => '2026-12-05']);
                $this->fail('Unauthorized operation succeeded.');
            } catch (AuthorizationException) {
                $this->assertSame(MaintenancePeriodStatus::Approved, $period->fresh()->status);
                $this->assertSame(1, $service->periods()->count());
            }
        }
    }

    public function test_supervisor_with_explicit_permission_cannot_open_and_revoked_assignment_still_blocks_close(): void
    {
        $actor = $this->manager('Supervisor')->givePermissionTo('maintenance.period.manage');
        $service = $this->service();
        $assignment = MaintenanceServiceSupervisor::factory()->forSupervisor($actor)->for($service, 'service')->create(['start_date' => now()->subDay(), 'end_date' => null]);
        try {
            $this->open($actor, $service);
            $this->fail('A supervisor must not open a period manually.');
        } catch (AuthorizationException) {
            $this->assertSame(0, $service->periods()->count());
        }
        $period = MaintenancePeriod::factory()->for($service, 'service')->create(['status' => MaintenancePeriodStatus::Approved]);
        $assignment->update(['active' => false]);
        $this->expectException(AuthorizationException::class);
        app(MaintenancePeriodLifecycle::class)->close($actor, $period->id);
    }

    #[DataProvider('missingRecords')]
    public function test_failure_after_persistence_rolls_back_operation(string $operation): void
    {
        $actor = $this->manager();
        $service = $this->service();
        $period = $operation === 'close' ? MaintenancePeriod::factory()->for($service, 'service')->create(['status' => MaintenancePeriodStatus::Approved])->refresh() : null;
        $original = $period?->getAttributes();
        $event = 'eloquent.'.($operation === 'open' ? 'created' : 'updated').': '.MaintenancePeriod::class;
        Event::listen($event, function (): void {
            throw new RuntimeException('Injected failure');
        });
        try {
            app(MaintenancePeriodLifecycle::class)->{$operation}($actor, $period?->id ?? $service->id, ['start_date' => '2026-11-05', 'end_date' => '2026-11-11']);
            $this->fail('Expected persistence failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Injected failure', $exception->getMessage());
        } finally {
            Event::forget($event);
        }
        $this->assertSame($period ? 1 : 0, $service->periods()->count());
        $this->assertSame($original, $period?->fresh()->getAttributes());
    }

    private function assertRejected(callable $operation, string $field): void
    {
        try {
            $operation();
            $this->fail('Expected validation rejection.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }
}
