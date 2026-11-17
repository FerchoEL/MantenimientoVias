<?php

namespace Tests\Feature;

use App\Filament\Resources\Tracks\Pages\CreateTrack;
use App\Filament\Resources\Tracks\Pages\EditTrack;
use App\Models\Plant;
use App\Models\Track;
use App\Models\User;
use App\TrackSketchStorage;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Google\Cloud\Core\RequestWrapper;
use Google\Cloud\Core\Upload\MultipartUploader;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\DatabaseTestCase;

class TrackSketchTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Storage::fake('gcs');
        config([
            'maintenance.image_disk' => 'gcs',
            'maintenance.sketch.max_upload_kilobytes' => 10240,
            'maintenance.sketch.max_pixels' => 40000000,
        ]);
    }

    public function test_it_stores_the_original_png_privately_with_a_unique_track_path(): void
    {
        $track = Track::factory()->create();
        $upload = UploadedFile::fake()->image('plano.png', 64, 32);
        $original = $upload->get();

        $stored = app(TrackSketchStorage::class)->replace($track, $upload);

        $this->assertSame('gcs', $stored->sketch_disk);
        $this->assertMatchesRegularExpression('#^mantenimiento-vias/croquis/vias/'.$track->id.'/[0-9a-f-]+\\.png$#', $stored->sketch_path);
        Storage::disk('gcs')->assertExists($stored->sketch_path);
        $this->assertSame('private', Storage::disk('gcs')->visibility($stored->sketch_path));
        $this->assertSame($original, Storage::disk('gcs')->get($stored->sketch_path));
        $this->assertStringNotContainsString('http', $stored->sketch_path);
    }

    public function test_it_accepts_a_valid_webp_without_changing_its_contents(): void
    {
        $track = Track::factory()->create();
        $temporaryPath = tempnam(sys_get_temp_dir(), 'track-sketch-');
        $image = imagecreatetruecolor(24, 12);
        imagewebp($image, $temporaryPath);
        imagedestroy($image);

        $upload = new UploadedFile($temporaryPath, 'plano.webp', 'image/webp', null, true);
        $original = file_get_contents($temporaryPath);

        $stored = app(TrackSketchStorage::class)->replace($track, $upload);

        $this->assertStringEndsWith('.webp', $stored->sketch_path);
        $this->assertSame($original, Storage::disk('gcs')->get($stored->sketch_path));

        unlink($temporaryPath);
    }

    public function test_it_rejects_corrupt_disguised_oversized_and_excessive_dimension_files(): void
    {
        $track = Track::factory()->create([
            'sketch_disk' => 'gcs',
            'sketch_path' => 'mantenimiento-vias/croquis/vias/old.png',
        ]);
        Storage::disk('gcs')->put($track->sketch_path, 'previous sketch');

        $disguisedPath = tempnam(sys_get_temp_dir(), 'track-sketch-');
        $disguisedImage = imagecreatetruecolor(20, 20);
        imagepng($disguisedImage, $disguisedPath);
        imagedestroy($disguisedImage);

        foreach ([
            UploadedFile::fake()->createWithContent('corrupt.png', 'not an image'),
            new UploadedFile($disguisedPath, 'wrong-extension.jpg', 'image/jpeg', null, true),
        ] as $upload) {
            try {
                app(TrackSketchStorage::class)->replace($track, $upload);
                $this->fail('The invalid croquis should not be accepted.');
            } catch (ValidationException) {
                // Expected: the existing reference is preserved.
            }
        }

        unlink($disguisedPath);

        config(['maintenance.sketch.max_upload_kilobytes' => 1]);
        $tooLarge = UploadedFile::fake()->create('large.png', 2, 'image/png');

        try {
            app(TrackSketchStorage::class)->replace($track, $tooLarge);
            $this->fail('The oversized croquis should not be accepted.');
        } catch (ValidationException) {
            // Expected.
        }

        config(['maintenance.sketch.max_pixels' => 100]);

        try {
            app(TrackSketchStorage::class)->replace($track, UploadedFile::fake()->image('large-dimensions.png', 20, 20));
            $this->fail('The excessive dimensions should not be accepted.');
        } catch (ValidationException) {
            // Expected.
        }

        $track->refresh();
        $this->assertSame('mantenimiento-vias/croquis/vias/old.png', $track->sketch_path);
        Storage::disk('gcs')->assertExists($track->sketch_path);
    }

    public function test_it_keeps_the_previous_object_after_a_successful_replacement_or_storage_failure(): void
    {
        $track = Track::factory()->create([
            'sketch_disk' => 'gcs',
            'sketch_path' => 'mantenimiento-vias/croquis/vias/old.png',
        ]);
        Storage::disk('gcs')->put($track->sketch_path, 'previous sketch');

        $stored = app(TrackSketchStorage::class)->replace($track, UploadedFile::fake()->image('replacement.png', 30, 30));

        Storage::disk('gcs')->assertExists('mantenimiento-vias/croquis/vias/old.png');
        Storage::disk('gcs')->assertExists($stored->sketch_path);

        config(['maintenance.image_disk' => 'unknown-disk']);

        try {
            app(TrackSketchStorage::class)->replace($stored, UploadedFile::fake()->image('cannot-store.png', 30, 30));
            $this->fail('An unknown disk should fail before changing the stored reference.');
        } catch (ValidationException) {
            // Expected.
        }

        $stored->refresh();
        $this->assertSame('gcs', $stored->sketch_disk);
        $this->assertNotSame('mantenimiento-vias/croquis/vias/old.png', $stored->sketch_path);
        Storage::disk('gcs')->assertExists($stored->sketch_path);
    }

    public function test_authorized_users_can_stream_a_private_croquis_and_supervisor_is_denied_by_current_policy(): void
    {
        $track = Track::factory()->create([
            'sketch_disk' => 'gcs',
            'sketch_path' => 'mantenimiento-vias/croquis/vias/1/croquis.png',
        ]);
        Storage::disk('gcs')->put($track->sketch_path, 'private image content');

        foreach (['Administrador', 'Jefe de supervisores'] as $role) {
            $response = $this->actingAs($this->userWithRole($role), 'web')->get(route('tracks.sketch.show', $track));

            $response->assertOk()
                ->assertHeader('content-type', 'image/png')
                ->assertHeaderContains('cache-control', 'private')
                ->assertHeaderContains('cache-control', 'no-store');
            $this->assertSame('private image content', $response->streamedContent());
        }

        $this->actingAs($this->userWithRole('Supervisor'), 'web')
            ->get(route('tracks.sketch.show', $track))
            ->assertForbidden();
    }

    public function test_edit_form_uploads_a_croquis_for_an_authorized_user_and_rejects_direct_supervisor_access(): void
    {
        $track = Track::factory()->create();
        $administrator = $this->userWithRole('Administrador');

        $this->actingAs($administrator, 'web');
        Livewire::test(EditTrack::class, ['record' => $track->getRouteKey()])
            ->fillForm(['sketch_upload' => UploadedFile::fake()->image('editor.png', 40, 20)])
            ->call('save')
            ->assertHasNoFormErrors();

        $track->refresh();
        $this->assertNotNull($track->sketch_path);
        Storage::disk('gcs')->assertExists($track->sketch_path);

        $this->actingAs($this->userWithRole('Supervisor'), 'web');
        Livewire::test(EditTrack::class, ['record' => $track->getRouteKey()])->assertForbidden();
    }

    public function test_create_form_allows_a_track_without_a_croquis(): void
    {
        $plant = Plant::factory()->create();
        $this->actingAs($this->userWithRole('Administrador'), 'web');

        Livewire::test(CreateTrack::class)
            ->fillForm(['plant_id' => $plant->id, 'name' => 'Vía sin croquis'])
            ->call('create')
            ->assertHasNoFormErrors();

        $track = Track::query()->where('name', 'Vía sin croquis')->firstOrFail();
        $this->assertNull($track->sketch_disk);
        $this->assertNull($track->sketch_path);
    }

    public function test_create_form_stores_and_persists_a_croquis_before_reporting_success(): void
    {
        $plant = Plant::factory()->create();
        $this->actingAs($this->userWithRole('Jefe de supervisores'), 'web');

        Livewire::test(CreateTrack::class)
            ->fillForm([
                'plant_id' => $plant->id,
                'name' => 'Vía con croquis',
                'sketch_upload' => UploadedFile::fake()->image('new-track.png', 40, 20),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $track = Track::query()->where('name', 'Vía con croquis')->firstOrFail();
        $this->assertSame('gcs', $track->sketch_disk);
        $this->assertNotNull($track->sketch_path);
        Storage::disk('gcs')->assertExists($track->sketch_path);

        $this->actingAs($this->userWithRole('Jefe de supervisores'), 'web')
            ->get(route('tracks.sketch.show', $track))
            ->assertOk();
    }

    public function test_create_form_compensates_when_the_croquis_cannot_be_stored(): void
    {
        $plant = Plant::factory()->create();
        $this->actingAs($this->userWithRole('Administrador'), 'web');
        config(['maintenance.image_disk' => 'unknown-disk']);

        Livewire::test(CreateTrack::class)
            ->fillForm([
                'plant_id' => $plant->id,
                'name' => 'Vía no confirmada',
                'sketch_upload' => UploadedFile::fake()->image('failed.png', 40, 20),
            ])
            ->call('create')
            ->assertHasErrors(['data.sketch_upload']);

        $this->assertDatabaseMissing('tracks', ['plant_id' => $plant->id, 'name' => 'Vía no confirmada']);
    }

    public function test_failed_creation_can_be_hydrated_and_retried_without_a_404(): void
    {
        $plant = Plant::factory()->create();
        $this->actingAs($this->userWithRole('Administrador'));
        config(['maintenance.image_disk' => 'unknown-disk']);
        $page = Livewire::test(CreateTrack::class)
            ->fillForm(['plant_id' => $plant->id, 'name' => 'Reintento',
                'sketch_upload' => UploadedFile::fake()->image('retry.png')])
            ->call('create')->assertHasErrors();
        config(['maintenance.image_disk' => 'gcs']);
        $page->call('create')->assertStatus(200)->assertHasNoErrors();
        $this->assertSame(1, Track::where('name', 'Reintento')->count());
    }

    public function test_create_form_removes_the_new_object_when_its_database_reference_cannot_be_saved(): void
    {
        $plant = Plant::factory()->create();
        $this->actingAs($this->userWithRole('Administrador'), 'web');

        Track::saving(function (Track $track): void {
            if ($track->isDirty('sketch_path')) {
                throw new RuntimeException('Simulated reference persistence failure.');
            }
        });

        Livewire::test(CreateTrack::class)
            ->fillForm([
                'plant_id' => $plant->id,
                'name' => 'Vía sin referencia',
                'sketch_upload' => UploadedFile::fake()->image('reference-failure.png', 40, 20),
            ])
            ->call('create')
            ->assertHasErrors(['data.sketch_upload']);

        $this->assertDatabaseMissing('tracks', ['plant_id' => $plant->id, 'name' => 'Vía sin referencia']);
        $this->assertSame([], Storage::disk('gcs')->allFiles());
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findByName($role, 'web'));

        return $user;
    }

    public function test_provider_that_closes_the_upload_stream_still_persists_the_edit(): void
    {
        $disk = Storage::disk('gcs');
        $proxy = \Mockery::mock($disk)->makePartial();
        $proxy->shouldReceive('put')->once()->andReturnUsing(function ($path, $stream, $options) use ($disk): bool {
            $result = $disk->put($path, $stream, $options);
            $transport = new RequestWrapper(['httpHandler' => fn () => new Response(200, [], '{}')]);
            $uploader = new MultipartUploader($transport, $stream, 'https://storage.invalid/upload');
            $uploader->upload();
            unset($uploader);
            $this->assertFalse(is_resource($stream));

            return $result;
        });
        Storage::set('gcs', $proxy);
        $track = Track::factory()->create();
        $this->actingAs($this->userWithRole('Administrador'));
        Livewire::test(EditTrack::class, ['record' => $track->id])
            ->fillForm(['sketch_upload' => UploadedFile::fake()->image('provider.png')])
            ->call('save')->assertHasNoErrors();
        $this->assertSame('gcs', $track->fresh()->sketch_disk);
        $disk->assertExists($track->fresh()->sketch_path);
    }

    public function test_temporary_upload_create_redirect_replace_and_private_view_complete_the_flow(): void
    {
        $this->actingAs($this->userWithRole('Administrador'));
        $plant = Plant::factory()->create();
        $file = UploadedFile::fake()->image('original.png', 50, 30);
        $bytes = $file->get();
        $page = Livewire::test(CreateTrack::class)->assertOk()
            ->assertFormFieldVisible('sketch_upload')
            ->fillForm(['plant_id' => $plant->id, 'name' => 'Flujo completo'])
            ->set('data.sketch_upload', [$file]);
        $this->assertSame([], Storage::disk('gcs')->allFiles());
        $page->call('create')->assertOk()->assertHasNoErrors()->assertNotified();
        $track = Track::where('name', 'Flujo completo')->firstOrFail();
        $page->assertRedirect(route('filament.admin.resources.tracks.edit', $track));
        $this->get(route('filament.admin.resources.tracks.edit', $track))->assertOk();
        $oldPath = $track->sketch_path;
        $this->assertSame('gcs', $track->sketch_disk);
        $this->assertCount(1, Storage::disk('gcs')->allFiles());
        $this->assertSame($bytes, $this->get(route('tracks.sketch.show', $track))->assertOk()->streamedContent());
        $edit = Livewire::test(EditTrack::class, ['record' => $track->id])
            ->assertActionVisible('viewSketch')->assertSee('Ver croquis')
            ->set('data.sketch_upload', [UploadedFile::fake()->image('replacement.png')])
            ->call('save')->assertOk()->assertHasNoErrors();
        $track->refresh();
        $this->assertNotSame($oldPath, $track->sketch_path);
        Storage::disk('gcs')->assertExists([$oldPath, $track->sketch_path]);
        $edit->call('save')->assertHasNoErrors();
        $this->assertCount(2, Storage::disk('gcs')->allFiles());
        Livewire::test(EditTrack::class, ['record' => $track->id])->assertActionVisible('viewSketch');
    }

    public function test_edit_partial_provider_failure_cleans_only_the_new_object_and_reports_no_success(): void
    {
        $track = Track::factory()->create();
        $track = app(TrackSketchStorage::class)->replace($track, UploadedFile::fake()->image('old.png'));
        $oldPath = $track->sketch_path;
        $disk = Storage::disk('gcs');
        $proxy = \Mockery::mock($disk)->makePartial();
        $proxy->shouldReceive('put')->once()->andReturnUsing(function ($path, $stream, $options) use ($disk): void {
            $disk->put($path, $stream, $options);
            throw new RuntimeException('Simulated uncertain provider response.');
        });
        Storage::set('gcs', $proxy);
        $this->actingAs($this->userWithRole('Administrador'));
        Livewire::test(EditTrack::class, ['record' => $track->id])
            ->set('data.sketch_upload', [UploadedFile::fake()->image('failed.png')])
            ->call('save')->assertHasFormErrors(['sketch_upload'])->assertNotNotified();
        $this->assertSame($oldPath, $track->fresh()->sketch_path);
        $this->assertSame([$oldPath], $disk->allFiles());
    }

    public function test_empty_sketch_and_revoked_permission_are_visible_and_enforced(): void
    {
        $track = Track::factory()->create();
        $user = $this->userWithRole('Administrador');
        $this->actingAs($user);
        $page = Livewire::test(EditTrack::class, ['record' => $track->id])
            ->assertActionHidden('viewSketch')
            ->assertSee('Esta vía no tiene un croquis registrado.')
            ->set('data.sketch_upload', [UploadedFile::fake()->image('denied.png')]);
        $user->syncRoles(['Supervisor']);
        $page->call('save')->assertForbidden();
        $this->assertSame([], Storage::disk('gcs')->allFiles());
        Livewire::test(CreateTrack::class)->assertForbidden();
        $this->get(route('tracks.sketch.show', $track))->assertForbidden();
    }

    public function test_reference_veto_keeps_the_old_reference_and_cleans_the_new_object(): void
    {
        $track = Track::factory()->create();
        $track = app(TrackSketchStorage::class)->replace($track, UploadedFile::fake()->image('old.png'));
        $oldPath = $track->sketch_path;
        Track::saving(fn (Track $model): ?bool => $model->isDirty('sketch_path') ? false : null);
        $this->actingAs($this->userWithRole('Administrador'));
        Livewire::test(EditTrack::class, ['record' => $track->id])
            ->set('data.sketch_upload', [UploadedFile::fake()->image('new.png')])
            ->call('save')->assertHasFormErrors(['sketch_upload'])->assertNotNotified();
        $this->assertSame($oldPath, $track->fresh()->sketch_path);
        $this->assertSame([$oldPath], Storage::disk('gcs')->allFiles());
    }

    public function test_read_provider_error_is_a_service_error_instead_of_a_route_404(): void
    {
        $track = Track::factory()->create(['sketch_disk' => 'gcs', 'sketch_path' => 'croquis.png']);
        $proxy = \Mockery::mock(Storage::disk('gcs'))->makePartial();
        $proxy->shouldReceive('readStream')->once()->andThrow(new RuntimeException('Simulated outage.'));
        Storage::set('gcs', $proxy);
        $this->actingAs($this->userWithRole('Administrador'));
        $this->get(route('tracks.sketch.show', $track))->assertStatus(503);
    }

    public function test_invalid_dimensions_are_rejected_before_creating_or_uploading_a_track(): void
    {
        $plant = Plant::factory()->create();
        config(['maintenance.sketch.max_pixels' => 10]);
        $this->actingAs($this->userWithRole('Administrador'));
        Livewire::test(CreateTrack::class)
            ->fillForm(['plant_id' => $plant->id, 'name' => 'Inválida'])
            ->set('data.sketch_upload', [UploadedFile::fake()->image('large.png', 20, 20)])
            ->call('create')->assertHasFormErrors(['sketch_upload'])->assertNotNotified();
        $this->assertDatabaseMissing('tracks', ['name' => 'Inválida']);
        $this->assertSame([], Storage::disk('gcs')->allFiles());
    }
}
