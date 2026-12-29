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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use League\Flysystem\GoogleCloudStorage\UniformBucketLevelAccessVisibility;
use Livewire\Livewire;
use Spatie\GoogleCloudStorage\GoogleCloudStorageServiceProvider;
use Tests\DatabaseTestCase;

class MaintenanceActivityEvidenceUploadTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Storage::fake('evidence');
        config([
            'filesystems.disks.evidence' => config('filesystems.disks.local'),
            'maintenance.evidence.disk' => 'evidence',
            'maintenance.evidence.max_upload_kilobytes' => 10240,
        ]);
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
            $this->assertSame('image/webp', $evidence->mime_type);
            $this->assertMatchesRegularExpression('#^maintenance/services/'.$service->id.'/activities/'.$activity->id.'/progress/'.$progress->id.'/[0-9a-f-]+\.webp$#', $evidence->path);
            $this->assertMatchesRegularExpression('#^maintenance/services/'.$service->id.'/activities/'.$activity->id.'/progress/'.$progress->id.'/[0-9a-f-]+-thumb\.webp$#', $evidence->thumbnail_path);
            Storage::disk('evidence')->assertExists($evidence->path);
            Storage::disk('evidence')->assertExists($evidence->thumbnail_path);
            $this->assertSame('private', Storage::disk('evidence')->visibility($evidence->path));
            $this->assertSame('private', Storage::disk('evidence')->visibility($evidence->thumbnail_path));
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

    public function test_normalizes_all_supported_jpeg_exif_orientations_and_persists_final_dimensions(): void
    {
        $expectedCorners = [
            1 => ['red', 'green', 'blue', 'yellow'],
            2 => ['green', 'red', 'yellow', 'blue'],
            3 => ['yellow', 'blue', 'green', 'red'],
            4 => ['blue', 'yellow', 'red', 'green'],
            5 => ['red', 'blue', 'green', 'yellow'],
            6 => ['blue', 'red', 'yellow', 'green'],
            7 => ['yellow', 'green', 'blue', 'red'],
            8 => ['green', 'yellow', 'red', 'blue'],
        ];

        foreach ($expectedCorners as $orientation => $expected) {
            $actor = $this->actor();
            [$service, $activity, $progress] = $this->scenario();
            $upload = $this->orientedJpeg($orientation);

            try {
                $evidence = app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $service->id, $activity->id, $progress->id, [$upload])->sole();
            } finally {
                @unlink($upload->getRealPath());
            }

            $storedPath = Storage::disk('evidence')->path($evidence->path);
            $dimensions = getimagesize($storedPath);

            $this->assertSame('image/webp', $evidence->mime_type);
            $this->assertSame($dimensions[0], $evidence->width);
            $this->assertSame($dimensions[1], $evidence->height);
            $this->assertSame($orientation >= 5 ? 80 : 120, $evidence->width);
            $this->assertSame($orientation >= 5 ? 120 : 80, $evidence->height);
            $this->assertSame($expected, $this->cornerColors($storedPath));
            if ($orientation > 1) {
                $this->assertArrayNotHasKey('Orientation', @exif_read_data($storedPath, 'IFD0', true, false)['IFD0'] ?? []);
            }
        }
    }

    public function test_png_transparency_and_webp_remain_unmodified_and_legible(): void
    {
        $actor = $this->actor();
        [$service, $activity, $progress] = $this->scenario();
        $path = tempnam(sys_get_temp_dir(), 'evidence-');
        $image = imagecreatetruecolor(20, 10);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagepng($image, $path);
        imagedestroy($image);

        try {
            $evidence = app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $service->id, $activity->id, $progress->id, [new UploadedFile($path, 'transparente.png', 'image/png', null, true)])->sole();
        } finally {
            @unlink($path);
        }

        $stored = imagecreatefromwebp(Storage::disk('evidence')->path($evidence->path));
        $color = imagecolorsforindex($stored, imagecolorat($stored, 0, 0));
        imagedestroy($stored);

        $this->assertSame('image/webp', $evidence->mime_type);
        $this->assertSame(127, $color['alpha']);
        $this->assertSame(20, $evidence->width);
        $this->assertSame(10, $evidence->height);
    }

    public function test_rejects_images_that_exceed_the_configured_pixel_limit_before_decoding(): void
    {
        config(['maintenance.evidence.max_pixels' => 100]);
        $actor = $this->actor();
        [$service, $activity, $progress] = $this->scenario();

        $this->expectValidation('photos', fn (): Collection => app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $service->id, $activity->id, $progress->id, [UploadedFile::fake()->image('large-dimensions.jpg', 11, 10)]));

        $this->assertSame(0, $activity->evidences()->count());
        Storage::disk('evidence')->assertEmpty();
    }

    public function test_completed_activity_accepts_photos_but_a_closed_period_does_not(): void
    {
        $actor = $this->actor();
        [$service, $activity, $progress] = $this->scenario(['status' => 'completed']);

        app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $service->id, $activity->id, $progress->id, [UploadedFile::fake()->image('complete.jpg')]);
        $progress->period->forceFill(['status' => MaintenancePeriodStatus::Submitted])->save();
        $this->expectValidation('maintenance_activity_progress_id', fn (): Collection => app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $service->id, $activity->id, $progress->id, [UploadedFile::fake()->image('submitted.jpg')]));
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
        $this->travelTo(Carbon::parse('2026-12-02 12:00:00', config('app.timezone')));
        [$service, $activity, $progress] = $this->scenario();
        $supervisor = $this->actor('Supervisor');
        MaintenanceServiceSupervisor::factory()->forSupervisor($supervisor)->for($service, 'service')->create([
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-02',
        ]);

        $evidence = app(MaintenanceActivityEvidenceUpload::class)->upload($supervisor, $service->id, $activity->id, $progress->id, [UploadedFile::fake()->image('supervisor.jpg')])->sole();

        $this->assertSame($supervisor->id, $evidence->uploaded_by);
        $this->actingAs($supervisor)->get(route('maintenance-activity-evidences.show', $evidence))
            ->assertOk()
            ->assertHeader('content-type', 'image/webp');
        $this->actingAs($supervisor)->get(route('maintenance-activity-evidences.thumbnail', $evidence))
            ->assertOk()
            ->assertHeader('content-type', 'image/webp');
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

        $main = $this->actingAs($actor)->get(route('maintenance-activity-evidences.show', $evidence));
        $main
            ->assertOk()
            ->assertHeader('content-type', 'image/webp')
            ->assertHeaderContains('cache-control', 'private')
            ->assertHeaderContains('cache-control', 'no-store')
            ->assertHeader('x-content-type-options', 'nosniff');
        $this->assertSame(Storage::disk('evidence')->size($evidence->path), strlen($main->streamedContent()));
        $this->actingAs($this->actor('Supervisor'))->get(route('maintenance-activity-evidences.show', $evidence))->assertForbidden();

        $this->actingAs($this->actor('Jefe de supervisores'))->get(route('maintenance-activity-evidences.show', $evidence))
            ->assertOk()
            ->assertHeader('content-type', 'image/webp');

        $thumbnail = $this->actingAs($actor)->get(route('maintenance-activity-evidences.thumbnail', $evidence));
        $thumbnail
            ->assertOk()
            ->assertHeader('content-type', 'image/webp');
        $this->assertSame(Storage::disk('evidence')->size($evidence->thumbnail_path), strlen($thumbnail->streamedContent()));
        $this->actingAs($this->actor('Supervisor'))->get(route('maintenance-activity-evidences.thumbnail', $evidence))->assertForbidden();
    }

    public function test_unauthenticated_users_cannot_consult_private_evidence(): void
    {
        $actor = $this->actor();
        [$service, $activity, $progress] = $this->scenario();
        $evidence = app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $service->id, $activity->id, $progress->id, [UploadedFile::fake()->image('private.png', 20, 10)])->sole();

        $this->get(route('maintenance-activity-evidences.show', $evidence))->assertRedirect(route('filament.admin.auth.login'));
        $this->get(route('maintenance-activity-evidences.thumbnail', $evidence))->assertRedirect(route('filament.admin.auth.login'));
    }

    public function test_optimizer_resizes_main_and_thumbnail_without_upscaling(): void
    {
        $actor = $this->actor();
        [$service, $activity, $progress] = $this->scenario();
        $upload = UploadedFile::fake()->image('large.jpg', 2_400, 1_200);

        $evidence = app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $service->id, $activity->id, $progress->id, [$upload])->sole();

        $mainDimensions = getimagesize(Storage::disk('evidence')->path($evidence->path));
        $thumbnailDimensions = getimagesize(Storage::disk('evidence')->path($evidence->thumbnail_path));

        $this->assertSame([1_920, 960], [$evidence->width, $evidence->height]);
        $this->assertSame([1_920, 960], [$mainDimensions[0], $mainDimensions[1]]);
        $this->assertSame([320, 160], [$thumbnailDimensions[0], $thumbnailDimensions[1]]);
    }

    public function test_historical_evidence_without_thumbnail_remains_available(): void
    {
        $actor = $this->actor();
        [$service, $activity, $progress] = $this->scenario();
        $evidence = MaintenanceActivityEvidence::factory()
            ->forProgress($progress)
            ->for($actor, 'uploadedBy')
            ->create(['disk' => 'evidence', 'thumbnail_path' => null]);
        Storage::disk('evidence')->put($evidence->path, 'historical image');

        $this->actingAs($actor)->get(route('maintenance-activity-evidences.show', $evidence))
            ->assertOk()
            ->assertHeader('content-type', 'image/jpeg');
        $this->actingAs($actor)->get(route('maintenance-activity-evidences.thumbnail', $evidence))->assertNotFound();
    }

    public function test_gcs_configuration_uses_the_uniform_bucket_visibility_handler(): void
    {
        config(['maintenance.evidence.disk' => 'local']);

        $this->assertSame('local', config('maintenance.evidence.disk'));
        $this->assertTrue(class_exists(UniformBucketLevelAccessVisibility::class));

        $configuration = (new GoogleCloudStorageServiceProvider($this->app))->prepareConfig(config('filesystems.disks.gcs'));

        $this->assertSame(UniformBucketLevelAccessVisibility::class, $configuration['visibilityHandler']);
        $this->assertSame('private', $configuration['visibility']);
    }

    public function test_gcs_selection_persists_both_evidence_versions_on_the_selected_disk(): void
    {
        Storage::fake('gcs');
        config([
            'maintenance.evidence.disk' => 'gcs',
            'filesystems.disks.gcs.bucket' => 'kpgroup-evidence-test',
            'filesystems.disks.gcs.project_id' => 'kpgroup-test',
        ]);
        $actor = $this->actor();
        [$service, $activity, $progress] = $this->scenario();

        $evidence = app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $service->id, $activity->id, $progress->id, [UploadedFile::fake()->image('gcs.jpg', 40, 20)])->sole();

        $this->assertSame('gcs', $evidence->disk);
        Storage::disk('gcs')->assertExists($evidence->path);
        Storage::disk('gcs')->assertExists($evidence->thumbnail_path);
    }

    public function test_historical_local_evidence_is_read_from_its_stored_disk_when_gcs_is_selected(): void
    {
        Storage::fake('local');
        Storage::fake('gcs');
        config([
            'maintenance.evidence.disk' => 'gcs',
            'filesystems.disks.gcs.bucket' => 'kpgroup-evidence-test',
            'filesystems.disks.gcs.project_id' => 'kpgroup-test',
        ]);
        $actor = $this->actor();
        [, $activity, $progress] = $this->scenario();
        $evidence = MaintenanceActivityEvidence::factory()
            ->forProgress($progress)
            ->for($actor, 'uploadedBy')
            ->create(['disk' => 'local', 'thumbnail_path' => null]);
        Storage::disk('local')->put($evidence->path, 'historical image');

        $this->actingAs($actor)->get(route('maintenance-activity-evidences.show', $evidence))
            ->assertOk()
            ->assertHeader('content-type', 'image/jpeg');
        Storage::disk('gcs')->assertMissing($evidence->path);
    }

    public function test_gcs_selection_without_a_bucket_is_rejected_before_storage(): void
    {
        config(['maintenance.evidence.disk' => 'gcs', 'filesystems.disks.gcs.bucket' => null]);
        $actor = $this->actor();
        [$service, $activity, $progress] = $this->scenario();

        $this->expectValidation('photos', fn (): Collection => app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $service->id, $activity->id, $progress->id, [UploadedFile::fake()->image('gcs.jpg')]));

        $this->assertSame(0, $activity->evidences()->count());
    }

    public function test_activity_history_uses_a_bounded_number_of_queries_for_multiple_evidence_records(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $actor = $this->actor();
        [$service, $firstActivity, $firstProgress] = $this->scenario();
        $secondActivity = MaintenanceActivity::factory()->for($service, 'service')->create();
        $secondProgress = $this->progress($secondActivity, '2026-12-03');
        $thirdActivity = MaintenanceActivity::factory()->for($service, 'service')->create();
        $thirdProgress = $this->progress($thirdActivity, '2026-12-04');
        foreach ([[$firstActivity, $firstProgress], [$secondActivity, $secondProgress], [$thirdActivity, $thirdProgress]] as [$activity, $progress]) {
            app(MaintenanceActivityEvidenceUpload::class)->upload($actor, $service->id, $activity->id, $progress->id, [UploadedFile::fake()->image('history.jpg', 40, 20)]);
        }

        $disk = Storage::disk('evidence');
        $proxy = \Mockery::mock($disk)->makePartial();
        $proxy->shouldNotReceive('readStream');
        $proxy->shouldNotReceive('get');
        Storage::set('evidence', $proxy);

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $this->actingAs($actor);
            Livewire::test(ActivitiesRelationManager::class, ['ownerRecord' => $service, 'pageClass' => ViewMaintenanceService::class])
                ->assertCanSeeTableRecords([$firstActivity, $secondActivity, $thirdActivity]);
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }

        $this->assertLessThanOrEqual(35, count($queries));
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

    private function orientedJpeg(int $orientation): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'evidence-');
        $image = imagecreatetruecolor(120, 80);
        $colors = [
            'red' => imagecolorallocate($image, 255, 0, 0),
            'green' => imagecolorallocate($image, 0, 255, 0),
            'blue' => imagecolorallocate($image, 0, 0, 255),
            'yellow' => imagecolorallocate($image, 255, 255, 0),
        ];
        imagefilledrectangle($image, 0, 0, 59, 39, $colors['red']);
        imagefilledrectangle($image, 60, 0, 119, 39, $colors['green']);
        imagefilledrectangle($image, 0, 40, 59, 79, $colors['blue']);
        imagefilledrectangle($image, 60, 40, 119, 79, $colors['yellow']);
        imagejpeg($image, $path, 100);
        imagedestroy($image);

        $jpeg = file_get_contents($path);
        $exif = "Exif\x00\x00II*\x00\x08\x00\x00\x00\x01\x00\x12\x01\x03\x00\x01\x00\x00\x00".pack('v', $orientation)."\x00\x00\x00\x00\x00\x00";
        file_put_contents($path, substr($jpeg, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2));

        return new UploadedFile($path, 'oriented.jpg', 'image/jpeg', null, true);
    }

    /** @return list<string> */
    private function cornerColors(string $path): array
    {
        $image = imagecreatefromwebp($path);
        $points = [
            [intdiv(imagesx($image), 4), intdiv(imagesy($image), 4)],
            [intdiv(imagesx($image) * 3, 4), intdiv(imagesy($image), 4)],
            [intdiv(imagesx($image), 4), intdiv(imagesy($image) * 3, 4)],
            [intdiv(imagesx($image) * 3, 4), intdiv(imagesy($image) * 3, 4)],
        ];
        $colors = array_map(function (array $point) use ($image): string {
            $pixel = imagecolorsforindex($image, imagecolorat($image, $point[0], $point[1]));
            $candidates = [
                'red' => [255, 0, 0],
                'green' => [0, 255, 0],
                'blue' => [0, 0, 255],
                'yellow' => [255, 255, 0],
            ];

            return array_key_first(collect($candidates)->sortBy(fn (array $candidate): int => ($pixel['red'] - $candidate[0]) ** 2 + ($pixel['green'] - $candidate[1]) ** 2 + ($pixel['blue'] - $candidate[2]) ** 2)->all());
        }, $points);
        imagedestroy($image);

        return $colors;
    }
}
