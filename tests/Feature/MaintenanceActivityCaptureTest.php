<?php

namespace Tests\Feature;

use App\Filament\Resources\MaintenanceServices\Pages\ViewMaintenanceService;
use App\Filament\Resources\MaintenanceServices\RelationManagers\ActivitiesRelationManager;
use App\Filament\Supervisor\Resources\MaintenanceServices\MaintenanceServiceResource as SupervisorMaintenanceServiceResource;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ListMaintenanceServices as SupervisorListMaintenanceServices;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ViewMaintenanceService as SupervisorViewMaintenanceService;
use App\MaintenanceActivityCapture;
use App\MaintenancePeriodStatus;
use App\MaintenanceServiceStatus;
use App\MaintenanceWorkProgram as MaintenanceWorkProgramLifecycle;
use App\MaintenanceWorkProgramStatus;
use App\Models\MaintenanceActivity;
use App\Models\MaintenanceActivityConcept;
use App\Models\MaintenanceActivityEvidence;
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
use App\ReportFrequency;
use Database\Seeders\RolePermissionSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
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

    private function item(MaintenanceService $service, MaintenanceWorkProgramStatus $status = MaintenanceWorkProgramStatus::Active, array $attributes = []): MaintenanceWorkProgramItem
    {
        MaintenanceWorkProgram::query()->create(['maintenance_service_id' => $service->id, 'status' => $status, 'revision' => 3]);
        if (! array_key_exists('track_id', $attributes) && ! array_key_exists('track_section_id', $attributes) && ! array_key_exists('track_switch_id', $attributes)) {
            $track = Track::factory()->for($service->plant)->create();
            $attributes['track_section_id'] = TrackSection::factory()->for($track)->create()->id;
        }

        return MaintenanceWorkProgramItem::factory()->for($service, 'service')->create($attributes);
    }

    /** @param array<int, UploadedFile> $photos */
    private function create(User $actor, MaintenanceService $service, MaintenanceWorkProgramItem $item, string $completion = 'completed', array $photos = []): MaintenanceActivity
    {
        if (! $service->periods()->exists()) {
            MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'status' => MaintenancePeriodStatus::Open]);
        }

        return app(MaintenanceActivityCapture::class)->createWithPhotos($actor, $service->id, [
            'maintenance_work_program_item_id' => $item->id,
            'selected_track_id' => $item->section?->track_id,
            'track_section_id' => $item->track_section_id,
            'track_switch_id' => $item->track_switch_id,
            'responsible_id' => $actor->id,
            'notes' => 'Captura de prueba',
            'execution_date' => '2026-11-05',
            'quantity' => '12.50',
            'completion' => $completion,
        ], $photos);
    }

    public function test_authorized_administrator_creates_a_snapshotted_activity_progress_and_event(): void
    {
        $actor = $this->actor();
        $service = $this->service();
        $track = Track::factory()->for($service->plant)->create();
        $section = TrackSection::factory()->for($track)->create();
        $item = $this->item($service, attributes: ['track_id' => $track->id, 'track_section_id' => $section->id]);
        $this->create($actor, $service, $item);
        $activity = $service->activities()->sole();

        $this->assertSame($item->maintenance_activity_concept_id, $activity->maintenance_activity_concept_id);
        $this->assertSame($item->maintenance_unit_id, $activity->maintenance_unit_id);
        $this->assertSame($item->id, $activity->program_snapshot['id']);
        $this->assertSame((float) $item->quantity, (float) $activity->program_snapshot['quantity']);
        $this->assertSame(1, $activity->events()->where('operation', 'created')->count());
        $this->assertSame(1, $activity->progresses()->count());
        $this->assertSame('programmed', $activity->origin);
        $this->assertNull($activity->deviation_reason);
        $this->assertSame('completed', $activity->status);
        $this->assertNull($activity->track_id);
        $this->assertSame($section->id, $activity->track_section_id);
        $this->assertNull($activity->track_switch_id);
        $this->assertSame((string) $item->quantity, (string) $item->fresh()->quantity);
        $this->assertDatabaseCount('maintenance_periods', 1);
    }

    public function test_capture_with_photos_associates_them_with_its_first_progress_without_duplicates(): void
    {
        Storage::fake('evidence');
        config(['maintenance.evidence.disk' => 'evidence']);
        $actor = $this->actor();
        $service = $this->service();
        $item = $this->item($service);

        $activity = $this->create($actor, $service, $item, 'in_progress', [
            UploadedFile::fake()->image('inicio-uno.jpg', 40, 20),
            UploadedFile::fake()->image('inicio-dos.png', 30, 10),
        ]);
        $progress = $activity->progresses()->sole();

        $this->assertSame(1, $service->activities()->count());
        $this->assertSame(1, $activity->progresses()->count());
        $this->assertSame('in_progress', $activity->status);
        $this->assertSame(2, $progress->evidences()->count());
        $this->assertSame(2, $activity->evidences()->count());
        $this->assertSame($progress->id, $activity->evidences()->first()->maintenance_activity_progress_id);
        $this->assertSame($actor->id, $activity->evidences()->first()->uploaded_by);
        Storage::disk('evidence')->assertExists($activity->evidences()->pluck('path')->all());
    }

    public function test_capture_reverts_its_activity_and_progress_when_an_integrated_photo_cannot_be_persisted(): void
    {
        Storage::fake('evidence');
        config(['maintenance.evidence.disk' => 'evidence']);
        $actor = $this->actor();
        $service = $this->service();
        $item = $this->item($service);
        MaintenanceActivityEvidence::saving(function (): void {
            throw new \RuntimeException('Simulated evidence persistence failure.');
        });

        try {
            $this->create($actor, $service, $item, 'completed', [UploadedFile::fake()->image('fallida.jpg', 20, 10)]);
            $this->fail('The integrated capture accepted a failed evidence.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('photos', $exception->errors());
        }

        $this->assertSame(0, $service->activities()->count());
        $this->assertDatabaseCount('maintenance_activity_progresses', 0);
        $this->assertDatabaseCount('maintenance_activity_events', 0);
        Storage::disk('evidence')->assertEmpty();
    }

    public function test_capture_rejects_more_than_two_photos_without_creating_records(): void
    {
        Storage::fake('evidence');
        config(['maintenance.evidence.disk' => 'evidence']);
        $actor = $this->actor();
        $service = $this->service();
        $item = $this->item($service);

        try {
            $this->create($actor, $service, $item, 'completed', [
                UploadedFile::fake()->image('uno.jpg', 20, 10),
                UploadedFile::fake()->image('dos.jpg', 20, 10),
                UploadedFile::fake()->image('tres.jpg', 20, 10),
            ]);
            $this->fail('The integrated capture accepted more than two photos.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('photos', $exception->errors());
        }

        $this->assertSame(0, $service->activities()->count());
        $this->assertDatabaseCount('maintenance_activity_progresses', 0);
        Storage::disk('evidence')->assertEmpty();
    }

    public function test_initial_capture_uses_completed_by_default_and_can_continue_in_progress(): void
    {
        $actor = $this->actor();
        $service = $this->service();
        $switch = TrackSwitch::factory()->for($service->plant)->create();
        $item = $this->item($service, attributes: ['track_switch_id' => $switch->id]);

        $completed = $this->create($actor, $service, $item, 'completed');
        $inProgress = $this->create($actor, $service, $item, 'in_progress');

        $this->assertSame('completed', $completed->status);
        $this->assertNotNull($completed->completed_at);
        $this->assertSame($switch->id, $completed->track_switch_id);
        $this->assertNull($completed->track_id);
        $this->assertNull($completed->track_section_id);
        $this->assertSame('completed', $completed->events()->sole()->after_values['status']);
        $this->assertSame('in_progress', $inProgress->status);
        $this->assertNull($inProgress->completed_at);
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

    public function test_add_progress_preserves_the_activity_and_records_dates_quantities_and_event(): void
    {
        $actor = $this->actor();
        $service = $this->service();
        $activity = $this->create($actor, $service, $this->item($service), 'in_progress');

        $progress = app(MaintenanceActivityCapture::class)->addProgress($actor, $service->id, $activity->id, [
            'execution_date' => '2026-11-06',
            'quantity' => '7.25',
            'notes' => 'Segundo día de trabajo.',
            'completion' => 'in_progress',
        ]);
        $activity->refresh();

        $this->assertSame(1, $service->activities()->count());
        $this->assertSame(2, $activity->progresses()->count());
        $this->assertSame('2026-11-06', $progress->execution_date->toDateString());
        $this->assertSame('7.25', $progress->quantity);
        $this->assertSame(['2026-11-05', '2026-11-06'], $activity->progresses()->orderBy('execution_date')->get()->map(fn ($progress): string => $progress->execution_date->toDateString())->all());
        $this->assertSame(19.75, (float) $activity->progresses()->sum('quantity'));
        $this->assertSame(1, $activity->events()->where('operation', 'progress_added')->count());
        $this->assertSame('in_progress', $activity->status);
        $this->assertSame((string) $activity->planned_quantity_reference, (string) $activity->fresh()->planned_quantity_reference);
    }

    public function test_add_progress_with_photos_links_them_only_to_the_new_progress(): void
    {
        Storage::fake('evidence');
        config(['maintenance.evidence.disk' => 'evidence']);
        $actor = $this->actor();
        $service = $this->service();
        $activity = $this->create($actor, $service, $this->item($service), 'in_progress');
        $firstProgress = $activity->progresses()->sole();

        $progress = app(MaintenanceActivityCapture::class)->addProgressWithPhotos($actor, $service->id, $activity->id, [
            'execution_date' => '2026-11-06',
            'quantity' => '7.25',
            'notes' => 'Segundo día de trabajo.',
            'completion' => 'completed',
        ], [
            UploadedFile::fake()->image('avance-uno.jpg', 40, 20),
            UploadedFile::fake()->image('avance-dos.png', 30, 10),
        ]);

        $this->assertSame(1, $service->activities()->count());
        $this->assertSame(2, $activity->fresh()->progresses()->count());
        $this->assertSame(0, $firstProgress->evidences()->count());
        $this->assertSame(2, $progress->evidences()->count());
        $this->assertSame(2, $activity->evidences()->count());
        $this->assertSame(19.75, (float) $activity->progresses()->sum('quantity'));
        $this->assertSame('completed', $activity->fresh()->status);
    }

    public function test_add_progress_does_not_fuse_independent_activities_with_the_same_concept(): void
    {
        $actor = $this->actor();
        $service = $this->service();
        $item = $this->item($service);

        $first = $this->create($actor, $service, $item, 'in_progress');
        $second = $this->create($actor, $service, $item, 'in_progress');
        app(MaintenanceActivityCapture::class)->addProgress($actor, $service->id, $first->id, [
            'execution_date' => '2026-11-06',
            'quantity' => '2.00',
            'completion' => 'in_progress',
        ]);

        $this->assertSame(2, $service->activities()->count());
        $this->assertSame(2, $first->fresh()->progresses()->count());
        $this->assertSame(1, $second->fresh()->progresses()->count());
    }

    public function test_add_progress_can_continue_the_same_activity_in_another_open_period(): void
    {
        $actor = $this->actor();
        $service = $this->service(['report_frequency' => ReportFrequency::None]);
        $firstPeriod = MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-11-01', 'end_date' => '2026-11-07', 'status' => MaintenancePeriodStatus::Open]);
        $secondPeriod = MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-11-08', 'end_date' => '2026-11-14', 'status' => MaintenancePeriodStatus::Open]);
        $activity = $this->create($actor, $service, $this->item($service), 'in_progress');

        $progress = app(MaintenanceActivityCapture::class)->addProgress($actor, $service->id, $activity->id, [
            'execution_date' => '2026-11-10',
            'quantity' => '3.00',
            'completion' => 'in_progress',
        ]);

        $this->assertSame($firstPeriod->id, $activity->progresses()->whereDate('execution_date', '2026-11-05')->sole()->maintenance_period_id);
        $this->assertSame($secondPeriod->id, $progress->maintenance_period_id);
        $this->assertSame(2, $activity->progresses()->count());
    }

    public function test_final_progress_completes_the_activity_without_changing_its_program_reference(): void
    {
        $actor = $this->actor();
        $service = $this->service();
        $item = $this->item($service, attributes: ['quantity' => '100.00']);
        $activity = $this->create($actor, $service, $item, 'in_progress');
        $snapshot = $activity->program_snapshot;

        app(MaintenanceActivityCapture::class)->addProgress($actor, $service->id, $activity->id, [
            'execution_date' => '2026-11-06',
            'quantity' => '7.25',
            'completion' => 'completed',
        ]);

        $activity->refresh();

        $this->assertSame('completed', $activity->status);
        $this->assertNotNull($activity->completed_at);
        $this->assertSame($item->id, $activity->maintenance_work_program_item_id);
        $this->assertSame($snapshot, $activity->program_snapshot);
        $this->assertSame('100.00', $item->fresh()->quantity);
        $this->assertSame('completed', $activity->events()->where('operation', 'progress_added')->sole()->after_values['status']);
    }

    public function test_completed_activity_rejects_additional_progress(): void
    {
        $actor = $this->actor();
        $service = $this->service();
        $activity = $this->create($actor, $service, $this->item($service), 'completed');

        try {
            app(MaintenanceActivityCapture::class)->addProgress($actor, $service->id, $activity->id, [
                'execution_date' => '2026-11-06',
                'quantity' => '1.00',
            ]);
            $this->fail('A completed activity accepted another progress.');
        } catch (ValidationException $exception) {
            $this->assertSame('La actividad no admite nuevos avances.', $exception->errors()['activity'][0]);
            $this->assertSame(1, $activity->fresh()->progresses()->count());
        }
    }

    public function test_historical_pending_activity_can_be_completed_without_another_quantity(): void
    {
        $actor = $this->actor();
        $service = $this->service();
        $activity = $this->create($actor, $service, $this->item($service), 'in_progress');
        $activity->forceFill(['status' => 'pending', 'started_at' => null, 'completed_at' => null])->save();

        $this->actingAs($actor);
        Livewire::test(ActivitiesRelationManager::class, ['ownerRecord' => $service, 'pageClass' => ViewMaintenanceService::class])
            ->assertActionVisible(TestAction::make('complete')->table($activity))
            ->callAction(TestAction::make('complete')->table($activity))
            ->assertHasNoFormErrors()
            ->assertActionHidden(TestAction::make('complete')->table($activity));

        $activity->refresh();
        $this->assertSame('completed', $activity->status);
        $this->assertNotNull($activity->completed_at);
        $this->assertSame(1, $activity->progresses()->count());
        $this->assertSame('pending', $activity->events()->where('operation', 'completed')->sole()->before_values['status']);
        $this->assertSame('completed', $activity->events()->where('operation', 'completed')->sole()->after_values['status']);

        $this->expectException(ValidationException::class);
        app(MaintenanceActivityCapture::class)->complete($actor, $service->id, $activity->id);
    }

    #[DataProvider('invalidProgressQuantities')]
    public function test_progress_rejects_invalid_quantities(mixed $quantity): void
    {
        $actor = $this->actor();
        $service = $this->service();
        $activity = $this->create($actor, $service, $this->item($service), 'in_progress');

        try {
            app(MaintenanceActivityCapture::class)->addProgress($actor, $service->id, $activity->id, [
                'execution_date' => '2026-11-06',
                'quantity' => $quantity,
                'completion' => 'in_progress',
            ]);
            $this->fail('An invalid quantity was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
            $this->assertSame(1, $activity->fresh()->progresses()->count());
        }
    }

    /** @return array<string, array{mixed}> */
    public static function invalidProgressQuantities(): array
    {
        return [
            'zero' => ['0'],
            'negative' => ['-1.00'],
            'too many decimals' => ['1.001'],
            'not numeric' => ['NaN'],
            'overflow' => ['10000000000.00'],
        ];
    }

    public function test_finalization_rejects_a_closed_period_and_a_supervisor_cannot_finish_a_foreign_activity(): void
    {
        $administrator = $this->actor();
        $supervisor = $this->actor('Supervisor');
        $service = $this->service();
        $foreignService = $this->service();
        MaintenanceServiceSupervisor::factory()->forSupervisor($supervisor)->for($service, 'service')->create(['start_date' => '2020-01-01', 'end_date' => null]);
        $activity = $this->create($administrator, $service, $this->item($service), 'in_progress');
        $foreignActivity = $this->create($administrator, $foreignService, $this->item($foreignService), 'in_progress');
        $service->periods()->sole()->update(['status' => MaintenancePeriodStatus::Closed]);

        try {
            app(MaintenanceActivityCapture::class)->complete($administrator, $service->id, $activity->id);
            $this->fail('A closed period allowed activity finalization.');
        } catch (ValidationException $exception) {
            $this->assertSame('La actividad sólo se puede finalizar con su último periodo abierto.', $exception->errors()['period'][0]);
            $this->assertSame('in_progress', $activity->fresh()->status);
        }

        $this->expectException(AuthorizationException::class);
        app(MaintenanceActivityCapture::class)->complete($supervisor, $foreignService->id, $foreignActivity->id);
    }

    public function test_supervisor_cannot_add_progress_to_another_service_or_manipulate_an_activity_id(): void
    {
        $administrator = $this->actor();
        $supervisor = $this->actor('Supervisor');
        $service = $this->service();
        $foreignService = $this->service();
        MaintenanceServiceSupervisor::factory()->forSupervisor($supervisor)->for($service, 'service')->create(['start_date' => '2020-01-01', 'end_date' => null]);
        $activity = $this->create($administrator, $service, $this->item($service), 'in_progress');
        $foreignActivity = $this->create($administrator, $foreignService, $this->item($foreignService), 'in_progress');

        try {
            app(MaintenanceActivityCapture::class)->addProgress($supervisor, $service->id, $foreignActivity->id, [
                'execution_date' => '2026-11-06',
                'quantity' => '1.00',
            ]);
            $this->fail('A foreign activity identifier was accepted.');
        } catch (ModelNotFoundException) {
            $this->assertSame(1, $activity->fresh()->progresses()->count());
        }

        $this->expectException(AuthorizationException::class);
        app(MaintenanceActivityCapture::class)->addProgress($supervisor, $foreignService->id, $foreignActivity->id, [
            'execution_date' => '2026-11-06',
            'quantity' => '1.00',
        ]);
    }

    public function test_add_progress_rejects_a_closed_period_without_creating_records(): void
    {
        $actor = $this->actor();
        $service = $this->service();
        $activity = $this->create($actor, $service, $this->item($service), 'in_progress');
        $service->periods()->sole()->update(['status' => MaintenancePeriodStatus::Closed]);

        $this->expectException(ValidationException::class);
        app(MaintenanceActivityCapture::class)->addProgress($actor, $service->id, $activity->id, [
            'execution_date' => '2026-11-06',
            'quantity' => '1.00',
        ]);
    }

    public function test_submitted_period_rejects_activity_and_progress_without_affecting_later_period(): void
    {
        $actor = $this->actor();
        $service = $this->service();
        $item = $this->item($service);
        $activity = $this->create($actor, $service, $item, 'in_progress');
        $period = $service->periods()->sole();
        $period->update(['status' => MaintenancePeriodStatus::Submitted]);
        try {
            $this->create($actor, $service, $item);
            $this->fail('Submitted period allowed a new activity.');
        } catch (ValidationException) {
            $this->assertSame(1, $service->activities()->count());
        }
        try {
            app(MaintenanceActivityCapture::class)->addProgress($actor, $service->id, $activity->id, ['execution_date' => '2026-11-06', 'quantity' => '1.00']);
            $this->fail('Submitted period allowed a new progress.');
        } catch (ValidationException) {
            $this->assertSame(1, $activity->progresses()->count());
        }
        MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'status' => MaintenancePeriodStatus::Open]);
        app(MaintenanceActivityCapture::class)->addProgress($actor, $service->id, $activity->id, ['execution_date' => '2026-12-01', 'quantity' => '1.00']);
        $this->assertSame(2, $activity->progresses()->count());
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

    public function test_reprogramming_and_cancelling_an_item_preserve_its_captured_activity(): void
    {
        $actor = $this->actor();
        $service = $this->service();
        $item = $this->item($service);
        $activity = $this->create($actor, $service, $item);
        $snapshot = $activity->program_snapshot;
        $plannedQuantity = $activity->planned_quantity_reference;

        app(MaintenanceWorkProgramLifecycle::class)->save($actor, $service->id, [
            'quantity' => '99.00',
            'reprogramming_reason' => 'Ajuste autorizado de cantidad planeada.',
        ], $item->id);
        app(MaintenanceWorkProgramLifecycle::class)->cancel($actor, $service->id, $item->id, 'Partida cancelada posteriormente.');

        $historicalActivity = $activity->fresh();

        $this->assertSame($item->id, $historicalActivity->maintenance_work_program_item_id);
        $this->assertSame($snapshot, $historicalActivity->program_snapshot);
        $this->assertSame((string) $plannedQuantity, (string) $historicalActivity->planned_quantity_reference);
        $this->assertSame(1, $historicalActivity->progresses()->count());
        $this->assertSame('cancelled', $item->fresh()->status);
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

    public function test_unprogrammed_activity_requires_a_reason_and_captures_it_with_its_structured_location(): void
    {
        $actor = $this->actor();
        $service = $this->service();
        $track = Track::factory()->for($service->plant)->create(['name' => 'Vía principal']);
        $section = TrackSection::factory()->for($track)->create(['name' => 'Tramo A']);
        MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'status' => MaintenancePeriodStatus::Open]);

        $activity = app(MaintenanceActivityCapture::class)->create($actor, $service->id, [
            'maintenance_activity_concept_id' => MaintenanceActivityConcept::factory()->create()->id,
            'maintenance_unit_id' => MaintenanceUnit::factory()->create()->id,
            'selected_track_id' => $track->id,
            'track_section_id' => $section->id,
            'responsible_id' => $actor->id,
            'execution_date' => '2026-11-05',
            'quantity' => '3.00',
            'deviation_reason' => ' Condición detectada durante inspección. ',
        ]);

        $this->assertNull($activity->track_id);
        $this->assertSame($section->id, $activity->track_section_id);
        $this->assertNull($activity->track_switch_id);
        $this->assertSame('unprogrammed', $activity->origin);
        $this->assertSame('Condición detectada durante inspección.', $activity->deviation_reason);
        $this->assertSame('Condición detectada durante inspección.', $activity->events()->sole()->after_values['deviation_reason']);
        $this->assertSame('2026-11-05', $activity->progresses()->sole()->execution_date->toDateString());

        $this->actingAs($actor);
        Livewire::test(ActivitiesRelationManager::class, ['ownerRecord' => $service, 'pageClass' => ViewMaintenanceService::class])
            ->assertCanSeeTableRecords([$activity])
            ->assertSee('No programada')
            ->assertSee('Sin partida programada')
            ->assertSee('Condición detectada durante inspección.');
    }

    public function test_unprogrammed_activity_rejects_blank_reason_and_ignores_a_falsified_origin(): void
    {
        $actor = $this->actor();
        $service = $this->service();
        $track = Track::factory()->for($service->plant)->create();
        $section = TrackSection::factory()->for($track)->create();
        MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'status' => MaintenancePeriodStatus::Open]);
        $data = [
            'maintenance_activity_concept_id' => MaintenanceActivityConcept::factory()->create()->id,
            'maintenance_unit_id' => MaintenanceUnit::factory()->create()->id,
            'selected_track_id' => $track->id,
            'track_section_id' => $section->id,
            'responsible_id' => $actor->id,
            'execution_date' => '2026-11-05',
            'quantity' => '3.00',
        ];

        foreach ([null, '   '] as $reason) {
            try {
                app(MaintenanceActivityCapture::class)->create($actor, $service->id, [...$data, 'deviation_reason' => $reason]);
                $this->fail('An unprogrammed activity without a reason was accepted.');
            } catch (ValidationException $exception) {
                $this->assertSame('Indique el motivo de la actividad no programada.', $exception->errors()['deviation_reason'][0]);
            }
        }

        $activity = app(MaintenanceActivityCapture::class)->create($actor, $service->id, [...$data, 'origin' => 'programmed', 'deviation_reason' => 'Trabajo adicional solicitado por el cliente.']);

        $this->assertSame('unprogrammed', $activity->origin);
        $this->assertSame('Trabajo adicional solicitado por el cliente.', $activity->deviation_reason);
        $this->assertDatabaseCount('maintenance_activities', 1);
    }

    public function test_capture_rejects_locations_from_another_plant_and_simultaneous_locations(): void
    {
        $actor = $this->actor();
        $service = $this->service();
        $track = Track::factory()->for($service->plant)->create();
        $section = TrackSection::factory()->for($track)->create();
        $otherSection = TrackSection::factory()->for(Track::factory()->for($service->plant)->create())->create();
        $foreignSection = TrackSection::factory()->for(Track::factory()->create())->create();
        MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'status' => MaintenancePeriodStatus::Open]);
        $data = [
            'maintenance_activity_concept_id' => MaintenanceActivityConcept::factory()->create()->id,
            'maintenance_unit_id' => MaintenanceUnit::factory()->create()->id,
            'responsible_id' => $actor->id,
            'execution_date' => '2026-11-05',
            'quantity' => '3.00',
        ];

        try {
            app(MaintenanceActivityCapture::class)->create($actor, $service->id, $data);
            $this->fail('A capture without a location was accepted.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('maintenance_activities', 0);
        }

        try {
            app(MaintenanceActivityCapture::class)->create($actor, $service->id, [...$data, 'selected_track_id' => $track->id]);
            $this->fail('A track without a section was accepted.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('maintenance_activities', 0);
        }

        try {
            app(MaintenanceActivityCapture::class)->create($actor, $service->id, [...$data, 'selected_track_id' => $track->id, 'track_section_id' => $otherSection->id]);
            $this->fail('A section from another track was accepted.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('maintenance_activities', 0);
        }

        try {
            app(MaintenanceActivityCapture::class)->create($actor, $service->id, [...$data, 'selected_track_id' => $track->id, 'track_section_id' => $foreignSection->id]);
            $this->fail('A section from another plant was accepted.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('maintenance_activities', 0);
        }

        try {
            app(MaintenanceActivityCapture::class)->create($actor, $service->id, [...$data, 'track_switch_id' => TrackSwitch::factory()->create()->id]);
            $this->fail('A switch from another plant was accepted.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('maintenance_activities', 0);
        }

        $this->expectException(ValidationException::class);
        app(MaintenanceActivityCapture::class)->create($actor, $service->id, [...$data, 'selected_track_id' => $track->id, 'track_section_id' => $section->id, 'track_switch_id' => TrackSwitch::factory()->for($service->plant)->create()->id]);
    }

    public function test_unprogrammed_activity_can_capture_an_active_switch_from_the_service_plant(): void
    {
        $actor = $this->actor();
        $service = $this->service();
        $switch = TrackSwitch::factory()->for($service->plant)->create();
        MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'status' => MaintenancePeriodStatus::Open]);

        $activity = app(MaintenanceActivityCapture::class)->create($actor, $service->id, [
            'maintenance_activity_concept_id' => MaintenanceActivityConcept::factory()->create()->id,
            'maintenance_unit_id' => MaintenanceUnit::factory()->create()->id,
            'track_switch_id' => $switch->id,
            'responsible_id' => $actor->id,
            'execution_date' => '2026-11-05',
            'quantity' => '3.00',
            'deviation_reason' => 'Mantenimiento correctivo no contemplado.',
        ]);

        $this->assertSame($switch->id, $activity->track_switch_id);
        $this->assertNull($activity->track_id);
        $this->assertNull($activity->track_section_id);
    }

    public function test_filament_location_type_changes_clear_incompatible_hidden_values(): void
    {
        $actor = $this->actor();
        $this->actingAs($actor);
        $service = $this->service();
        $track = Track::factory()->for($service->plant)->create();
        $section = TrackSection::factory()->for($track)->create();
        $switch = TrackSwitch::factory()->for($service->plant)->create();

        Livewire::test(ActivitiesRelationManager::class, ['ownerRecord' => $service, 'pageClass' => ViewMaintenanceService::class])
            ->call('mountAction', 'create', [], ['table' => true])
            ->set('mountedActions.0.data.location_type', 'track')
            ->set('mountedActions.0.data.selected_track_id', $track->id)
            ->set('mountedActions.0.data.track_section_id', $section->id)
            ->assertSet('mountedActions.0.data.track_id', null)
            ->assertSet('mountedActions.0.data.track_switch_id', null)
            ->set('mountedActions.0.data.location_type', 'switch')
            ->assertSet('mountedActions.0.data.selected_track_id', null)
            ->assertSet('mountedActions.0.data.track_id', null)
            ->assertSet('mountedActions.0.data.track_section_id', null)
            ->set('mountedActions.0.data.track_switch_id', $switch->id)
            ->set('mountedActions.0.data.location_type', 'track')
            ->assertSet('mountedActions.0.data.track_switch_id', null);
    }

    public function test_filament_capture_preloads_a_program_item_and_lists_the_saved_activity(): void
    {
        Storage::fake('evidence');
        config(['maintenance.evidence.disk' => 'evidence']);
        $actor = $this->actor();
        $this->actingAs($actor);
        $service = $this->service();
        $track = Track::factory()->for($service->plant)->create(['name' => 'Vía principal']);
        $section = TrackSection::factory()->for($track)->create(['name' => 'Tramo A']);
        $item = $this->item($service, attributes: ['track_id' => $track->id, 'track_section_id' => $section->id]);
        MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'status' => MaintenancePeriodStatus::Open]);
        $manager = Livewire::test(ActivitiesRelationManager::class, ['ownerRecord' => $service, 'pageClass' => ViewMaintenanceService::class]);

        $manager->call('mountAction', 'create', [], ['table' => true])
            ->set('mountedActions.0.data.deviation_reason', 'Motivo temporal')
            ->set('mountedActions.0.data.maintenance_work_program_item_id', $item->id)
            ->assertSet('mountedActions.0.data.maintenance_activity_concept_id', null)
            ->assertSet('mountedActions.0.data.maintenance_unit_id', $item->maintenance_unit_id)
            ->assertSet('mountedActions.0.data.location_type', 'track')
            ->assertSet('mountedActions.0.data.selected_track_id', $track->id)
            ->assertSet('mountedActions.0.data.track_section_id', $section->id)
            ->assertSet('mountedActions.0.data.deviation_reason', null)
            ->set('mountedActions.0.data.execution_date', '2026-11-05')
            ->set('mountedActions.0.data.quantity', '4.50')
            ->set('mountedActions.0.data.responsible_id', $actor->id)
            ->set('mountedActions.0.data.photos', [UploadedFile::fake()->image('formulario.jpg', 20, 10)])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $manager->assertCanSeeTableRecords([$service->activities()->sole()])
            ->assertSee('Vía principal')
            ->assertSee('Tramo A')
            ->assertSee('Programada')
            ->assertSee('Partida #'.$item->id)
            ->assertSee('Completada');

        $this->assertSame('completed', $service->activities()->sole()->status);
        $this->assertSame(1, $service->activities()->sole()->progresses()->sole()->evidences()->count());
    }

    public function test_filament_add_progress_shows_the_activity_context_and_history(): void
    {
        Storage::fake('evidence');
        config(['maintenance.evidence.disk' => 'evidence']);
        $actor = $this->actor();
        $this->actingAs($actor);
        $service = $this->service();
        $activity = $this->create($actor, $service, $this->item($service), 'in_progress');

        $manager = Livewire::test(ActivitiesRelationManager::class, ['ownerRecord' => $service, 'pageClass' => ViewMaintenanceService::class]);
        $manager->assertActionVisible(TestAction::make('addProgress')->table($activity))
            ->assertActionVisible(TestAction::make('complete')->table($activity))
            ->assertSee('En proceso')
            ->callAction(TestAction::make('addProgress')->table($activity), data: [
                'execution_date' => '2026-11-06',
                'quantity' => '5.50',
                'completion' => 'completed',
                'notes' => 'Avance del segundo día.',
                'photos' => [UploadedFile::fake()->image('avance-formulario.jpg', 20, 10)],
            ])
            ->assertHasNoFormErrors()
            ->assertCanSeeTableRecords([$activity])
            ->assertSee('Total acumulado')
            ->assertSee('18.00')
            ->assertSee('Completada')
            ->assertSee('Avance del segundo día.');

        $this->assertSame(2, $activity->fresh()->progresses()->count());
        $this->assertSame(1, $activity->fresh()->progresses()->orderByDesc('id')->firstOrFail()->evidences()->count());
    }

    public function test_assigned_supervisor_uses_its_operational_service_screen_to_capture_an_activity(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));
        $actor = $this->actor('Supervisor');
        $this->actingAs($actor);
        $service = $this->service();
        $plannedService = $this->service(['status' => MaintenanceServiceStatus::Planned]);
        $foreignService = $this->service();
        MaintenanceServiceSupervisor::factory()->forSupervisor($actor)->for($service, 'service')->create();
        MaintenanceServiceSupervisor::factory()->forSupervisor($actor)->for($plannedService, 'service')->create();
        $track = Track::factory()->for($service->plant)->create(['name' => 'Vía operativa']);
        $section = TrackSection::factory()->for($track)->create(['name' => 'Tramo operativo']);
        $item = $this->item($service, attributes: ['track_id' => $track->id, 'track_section_id' => $section->id]);
        MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'status' => MaintenancePeriodStatus::Open]);

        $this->assertSame('Mis servicios activos', SupervisorMaintenanceServiceResource::getNavigationLabel());
        $captureUrl = SupervisorMaintenanceServiceResource::getActivitiesCaptureUrl($service);
        $this->assertStringContainsString('relation=actividades', $captureUrl);
        $this->assertStringContainsString('actionComponent=activities', $captureUrl);
        $this->assertStringContainsString('tableAction=create', $captureUrl);
        Livewire::test(SupervisorListMaintenanceServices::class)
            ->assertCanSeeTableRecords([$service])
            ->assertCanNotSeeTableRecords([$plannedService])
            ->assertCanNotSeeTableRecords([$foreignService])
            ->assertTableActionVisible('captureActivities', $service)
            ->assertTableActionHasUrl('captureActivities', $captureUrl, $service);
        Livewire::test(SupervisorViewMaintenanceService::class, ['record' => $service->id])
            ->assertActionVisible('captureActivities')
            ->assertActionHasUrl('captureActivities', $captureUrl);
        Livewire::test(ActivitiesRelationManager::class, ['ownerRecord' => $service, 'pageClass' => SupervisorViewMaintenanceService::class])
            ->set('defaultActionComponent', 'activities')
            ->set('defaultTableAction', 'create')
            ->call('loadTable')
            ->call('mountDefaultActions')
            ->assertActionMounted()
            ->assertSet('mountedActions.0.name', 'create')
            ->assertSet('mountedActions.0.context.table', true)
            ->assertSet('mountedActions.0.context.mountedFromUrl', true);
        Livewire::test(ActivitiesRelationManager::class, ['ownerRecord' => $service, 'pageClass' => SupervisorViewMaintenanceService::class])
            ->call('mountAction', 'create', [], ['table' => true])
            ->set('mountedActions.0.data.maintenance_work_program_item_id', $item->id)
            ->assertSet('mountedActions.0.data.maintenance_activity_concept_id', null)
            ->assertSet('mountedActions.0.data.maintenance_activity_suboption_id', null)
            ->assertSet('mountedActions.0.data.maintenance_unit_id', $item->maintenance_unit_id)
            ->assertSet('mountedActions.0.data.selected_track_id', $track->id)
            ->assertSet('mountedActions.0.data.track_section_id', $section->id)
            ->assertSet('mountedActions.0.data.responsible_id', $actor->id)
            ->set('mountedActions.0.data.execution_date', '2026-11-05')
            ->set('mountedActions.0.data.quantity', '4.50')
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertCanSeeTableRecords([$service->activities()->sole()])
            ->assertSee('Vía operativa')
            ->assertSee('Tramo operativo');

        $this->assertSame(1, $service->activities()->count());
        $this->assertSame(1, $service->activities()->sole()->progresses()->count());
        $this->assertSame(1, $service->activities()->sole()->events()->count());
    }
}
