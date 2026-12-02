<?php

namespace Tests\Feature;

use App\Filament\Resources\MaintenanceServices\Pages\ViewMaintenanceService;
use App\Filament\Resources\MaintenanceServices\RelationManagers\ActivitiesRelationManager;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ViewMaintenanceService as SupervisorViewMaintenanceService;
use App\MaintenanceActivityEvidenceUpload;
use App\MaintenancePeriodStatus;
use App\MaintenanceServiceStatus;
use App\Models\MaintenanceActivity;
use App\Models\MaintenanceActivityEvidence;
use App\Models\MaintenanceActivityProgress;
use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\MaintenanceServiceSupervisor;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\DatabaseTestCase;

class MaintenanceActivityEvidenceUploadTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Storage::fake('evidence');
        config(['maintenance.evidence.disk' => 'evidence', 'maintenance.evidence.max_upload_kilobytes' => 10240]);
    }

    public function test_authorized_upload_stores_two_private_images_with_verified_metadata(): void
    {
        $actor = $this->actor();
        [$service, $activity, $progress] = $this->scenario();
        $uploads = [UploadedFile::fake()->image('primera.jpg', 40, 20), UploadedFile::fake()->image('segunda.png', 30, 10)];

        $evidences = app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $service->id, $activity->id, $progress->id, $uploads);

        $this->assertCount(2, $evidences);
        foreach ($evidences as $evidence) {
            $this->assertSame('evidence', $evidence->disk);
            $this->assertSame($activity->id, $evidence->maintenance_activity_id);
            $this->assertSame($progress->id, $evidence->maintenance_activity_progress_id);
            $this->assertSame($actor->id, $evidence->uploaded_by);
            $this->assertGreaterThan(0, $evidence->size_bytes);
            $this->assertGreaterThan(0, $evidence->width);
            $this->assertGreaterThan(0, $evidence->height);
            $this->assertMatchesRegularExpression('#^maintenance/services/'.$service->id.'/activities/'.$activity->id.'/progress/'.$progress->id.'/[0-9a-f-]+\.(jpg|png)$#', $evidence->path);
            Storage::disk('evidence')->assertExists($evidence->path);
            $this->assertSame('private', Storage::disk('evidence')->visibility($evidence->path));
        }
        $this->assertSame('pending', $activity->fresh()->status);
        $this->assertSame('10.00', $progress->fresh()->quantity);
    }

    public function test_limits_reject_excess_files_without_storing_a_partial_batch(): void
    {
        $actor = $this->actor();
        [$service, $activity, $progress] = $this->scenario();

        $this->expectValidation('photos', function () use ($actor, $service, $activity, $progress): void {
            app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $service->id, $activity->id, $progress->id, [
                UploadedFile::fake()->image('one.jpg'),
                UploadedFile::fake()->image('two.jpg'),
                UploadedFile::fake()->image('three.jpg'),
            ]);
        });

        $this->assertSame(0, $activity->evidences()->count());
        Storage::disk('evidence')->assertEmpty();
    }

    public function test_progress_and_activity_caps_are_rechecked_against_existing_evidences(): void
    {
        $actor = $this->actor();
        [$service, $activity, $first] = $this->scenario();
        $second = $this->progress($activity, '2026-12-03');
        $third = $this->progress($activity, '2026-12-04');
        $this->seedEvidence($first, $actor, 2);

        $this->expectValidation('photos', fn (): Collection => app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $service->id, $activity->id, $first->id, [UploadedFile::fake()->image('blocked.jpg')]));
        $this->seedEvidence($second, $actor, 1);
        $stored = app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $service->id, $activity->id, $second->id, [UploadedFile::fake()->image('fourth.jpg')]);

        $this->assertCount(1, $stored);
        $this->assertSame(4, $activity->evidences()->count());
        $this->expectValidation('photos', fn (): Collection => app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $service->id, $activity->id, $third->id, [UploadedFile::fake()->image('fifth.jpg')]));
        $this->assertSame(4, $activity->evidences()->count());
    }

    public function test_rejects_files_that_are_not_real_allowed_images_or_are_too_large(): void
    {
        $actor = $this->actor();
        [$service, $activity, $progress] = $this->scenario();

        foreach ([
            UploadedFile::fake()->create('document.pdf', 10, 'application/pdf'),
            UploadedFile::fake()->createWithContent('graphic.svg', '<svg></svg>'),
            UploadedFile::fake()->createWithContent('corrupt.jpg', 'not an image'),
            UploadedFile::fake()->create('large.jpg', 10241, 'image/jpeg'),
        ] as $upload) {
            $this->expectValidation('photos', fn (): Collection => app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $service->id, $activity->id, $progress->id, [$upload]));
        }

        $this->assertSame(0, $activity->evidences()->count());
        Storage::disk('evidence')->assertEmpty();
    }

    public function test_rejects_an_image_whose_extension_does_not_match_its_contents(): void
    {
        $actor = $this->actor();
        [$service, $activity, $progress] = $this->scenario();
        $path = tempnam(sys_get_temp_dir(), 'evidence-');
        $image = imagecreatetruecolor(20, 20);
        imagepng($image, $path);
        imagedestroy($image);

        try {
            $this->expectValidation('photos', fn (): Collection => app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $service->id, $activity->id, $progress->id, [new UploadedFile($path, 'disguised.jpg', 'image/jpeg', null, true)]));
        } finally {
            unlink($path);
        }

        Storage::disk('evidence')->assertEmpty();
    }

    public function test_accepts_webp_when_the_runtime_supports_it(): void
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('The runtime does not support WebP creation.');
        }
        $actor = $this->actor();
        [$service, $activity, $progress] = $this->scenario();
        $path = tempnam(sys_get_temp_dir(), 'evidence-');
        $image = imagecreatetruecolor(20, 20);
        imagewebp($image, $path);
        imagedestroy($image);

        try {
            $evidence = app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $service->id, $activity->id, $progress->id, [new UploadedFile($path, 'foto.webp', 'image/webp', null, true)])->sole();
        } finally {
            unlink($path);
        }

        $this->assertSame('image/webp', $evidence->mime_type);
        Storage::disk('evidence')->assertExists($evidence->path);
    }

    public function test_completed_activity_accepts_photos_but_a_closed_period_does_not(): void
    {
        $actor = $this->actor();
        [$service, $activity, $progress] = $this->scenario(['status' => 'completed']);

        app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $service->id, $activity->id, $progress->id, [UploadedFile::fake()->image('complete.jpg')]);
        $progress->period->forceFill(['status' => MaintenancePeriodStatus::Closed])->save();

        $this->expectValidation('maintenance_activity_progress_id', fn (): Collection => app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $service->id, $activity->id, $progress->id, [UploadedFile::fake()->image('closed.jpg')]));
        $this->assertSame(1, $activity->evidences()->count());
    }

    public function test_unassigned_supervisor_and_cross_service_progress_are_rejected(): void
    {
        [$service, $activity, $progress] = $this->scenario();
        $supervisor = $this->actor('Supervisor');

        try {
            app(MaintenanceActivityEvidenceUpload::class)->upload($supervisor, $service->id, $activity->id, $progress->id, [UploadedFile::fake()->image('denied.jpg')]);
            $this->fail('Accepted an upload from an unassigned supervisor.');
        } catch (AuthorizationException) {
            // Expected.
        }

        $actor = $this->actor();
        [$otherService, $otherActivity, $otherProgress] = $this->scenario();
        $this->expectException(ModelNotFoundException::class);
        app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $service->id, $activity->id, $otherProgress->id, [UploadedFile::fake()->image('foreign.jpg')]);
    }

    public function test_assigned_supervisor_can_upload_for_the_progress_execution_date(): void
    {
        [$service, $activity, $progress] = $this->scenario();
        $supervisor = $this->actor('Supervisor');
        MaintenanceServiceSupervisor::factory()->forSupervisor($supervisor)->for($service, 'service')->create([
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-02',
        ]);

        $evidence = app(MaintenanceActivityEvidenceUpload::class)->upload($supervisor, $service->id, $activity->id, $progress->id, [UploadedFile::fake()->image('supervisor.jpg')])->sole();

        $this->assertSame($supervisor->id, $evidence->uploaded_by);
    }

    public function test_supervisor_panel_shows_the_photo_action_for_an_assigned_service(): void
    {
        [$service, $activity] = $this->scenario();
        $supervisor = $this->actor('Supervisor');
        MaintenanceServiceSupervisor::factory()->forSupervisor($supervisor)->for($service, 'service')->create([
            'start_date' => '2026-12-01',
            'end_date' => null,
        ]);
        Filament::setCurrentPanel(Filament::getPanel('supervisor'));
        $this->actingAs($supervisor);

        Livewire::test(ActivitiesRelationManager::class, ['ownerRecord' => $service, 'pageClass' => SupervisorViewMaintenanceService::class])
            ->assertActionVisible(TestAction::make('addPhotos')->table($activity));
    }

    public function test_storage_or_database_failure_leaves_no_orphaned_files_or_rows(): void
    {
        $actor = $this->actor();
        [$service, $activity, $progress] = $this->scenario();
        MaintenanceActivityEvidence::saving(function (): void {
            throw new \RuntimeException('Simulated database failure.');
        });

        $this->expectValidation('photos', fn (): Collection => app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $service->id, $activity->id, $progress->id, [UploadedFile::fake()->image('failed.jpg')]));

        $this->assertSame(0, $activity->evidences()->count());
        Storage::disk('evidence')->assertEmpty();
    }

    public function test_storage_failure_leaves_no_evidence_record(): void
    {
        $actor = $this->actor();
        [$service, $activity, $progress] = $this->scenario();
        $disk = Storage::disk('evidence');
        $proxy = \Mockery::mock($disk)->makePartial();
        $proxy->shouldReceive('put')->once()->andReturnFalse();
        Storage::set('evidence', $proxy);

        $this->expectValidation('photos', fn (): Collection => app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $service->id, $activity->id, $progress->id, [UploadedFile::fake()->image('unavailable.jpg')]));

        $this->assertSame(0, $activity->evidences()->count());
        $disk->assertEmpty();
    }

    public function test_authorized_users_can_view_private_evidence_but_foreign_supervisors_cannot(): void
    {
        $actor = $this->actor();
        [$service, $activity, $progress] = $this->scenario();
        $upload = UploadedFile::fake()->image('private.png', 20, 10);
        $evidence = app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $service->id, $activity->id, $progress->id, [$upload])->sole();

        $this->actingAs($actor)->get(route('maintenance-activity-evidences.show', $evidence))
            ->assertOk()
            ->assertHeader('content-type', 'image/png')
            ->assertHeaderContains('cache-control', 'private')
            ->assertHeaderContains('cache-control', 'no-store')
            ->assertHeader('x-content-type-options', 'nosniff');
        $this->actingAs($this->actor('Supervisor'))->get(route('maintenance-activity-evidences.show', $evidence))->assertForbidden();
    }

    public function test_relation_manager_allows_an_authorized_user_to_add_photos_to_a_selected_progress(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $actor = $this->actor();
        [$service, $activity, $progress] = $this->scenario();
        $this->actingAs($actor);

        Livewire::test(ActivitiesRelationManager::class, ['ownerRecord' => $service, 'pageClass' => ViewMaintenanceService::class])
            ->assertActionVisible(TestAction::make('addPhotos')->table($activity))
            ->callAction(TestAction::make('addPhotos')->table($activity), [
                'maintenance_activity_progress_id' => $progress->id,
                'photos' => [UploadedFile::fake()->image('panel.jpg', 20, 10)],
            ])
            ->assertHasNoFormErrors();

        $this->assertSame(1, $progress->evidences()->count());
    }

    /** @return array{MaintenanceService, MaintenanceActivity, MaintenanceActivityProgress} */
    private function scenario(array $activityAttributes = []): array
    {
        $service = MaintenanceService::factory()->create(['status' => MaintenanceServiceStatus::Active]);
        $activity = MaintenanceActivity::factory()->for($service, 'service')->create($activityAttributes);

        return [$service, $activity, $this->progress($activity, '2026-12-02')];
    }

    private function progress(MaintenanceActivity $activity, string $date): MaintenanceActivityProgress
    {
        $period = MaintenancePeriod::factory()->for($activity->service, 'service')->create([
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-15',
            'status' => MaintenancePeriodStatus::Open,
        ]);
        $actor = User::factory()->create();

        return MaintenanceActivityProgress::factory()->for($activity, 'activity')->for($period, 'period')->create([
            'execution_date' => $date,
            'captured_by' => $actor->id,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);
    }

    private function actor(string $role = 'Administrador'): User
    {
        return User::factory()->create()->assignRole($role);
    }

    private function seedEvidence(MaintenanceActivityProgress $progress, User $actor, int $count): void
    {
        MaintenanceActivityEvidence::factory()->count($count)->forProgress($progress)->for($actor, 'uploadedBy')->create();
    }

    private function expectValidation(string $field, \Closure $operation): void
    {
        try {
            $operation();
            $this->fail('Expected validation to reject the upload.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }
}
