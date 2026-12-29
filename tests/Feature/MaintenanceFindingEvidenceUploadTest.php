<?php

namespace Tests\Feature;

use App\MaintenanceFindingCapture;
use App\MaintenanceFindingEvidenceUpload;
use App\MaintenancePeriodStatus;
use App\MaintenanceServiceStatus;
use App\Models\MaintenanceFinding;
use App\Models\MaintenanceFindingEvidence;
use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\MaintenanceServiceSupervisor;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\DatabaseTestCase;

class MaintenanceFindingEvidenceUploadTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00', config('app.timezone')));
        Storage::fake('finding-evidence');
        config(['maintenance.finding_evidence.disk' => 'finding-evidence']);
    }

    public function test_authorized_upload_stores_two_private_webp_versions_for_a_finding(): void
    {
        $actor = $this->user('Administrador');
        [$service, $finding] = $this->finding($actor);

        $evidences = app(MaintenanceFindingEvidenceUpload::class)->upload($actor, $service->id, $finding->id, [
            UploadedFile::fake()->image('uno.jpg', 40, 20),
            UploadedFile::fake()->image('dos.png', 30, 10),
        ]);

        $this->assertCount(2, $evidences);
        foreach ($evidences as $evidence) {
            $this->assertSame($finding->id, $evidence->maintenance_finding_id);
            $this->assertSame($actor->id, $evidence->uploaded_by);
            $this->assertSame('finding-evidence', $evidence->disk);
            $this->assertSame('image/webp', $evidence->mime_type);
            Storage::disk('finding-evidence')->assertExists([$evidence->path, $evidence->thumbnail_path]);
        }
    }

    public function test_initial_capture_with_a_failed_photo_reverts_the_new_finding(): void
    {
        $actor = $this->user('Administrador');
        [$service, $period] = $this->context();
        MaintenanceFindingEvidence::saving(function (): void {
            throw new \RuntimeException('Simulated evidence persistence failure.');
        });

        $this->expectValidation('photos', fn (): MaintenanceFinding => app(MaintenanceFindingCapture::class)->createWithPhotos($actor, $service->id, [
            'maintenance_period_id' => $period->id,
            'detected_at' => '2026-12-10',
            'description' => 'Hallazgo con fallo de foto.',
        ], [UploadedFile::fake()->image('fallida.jpg', 20, 10)]));
        $this->assertDatabaseCount('maintenance_findings', 0);
        $this->assertDatabaseCount('maintenance_finding_evidences', 0);
        Storage::disk('finding-evidence')->assertEmpty();
    }

    public function test_upload_enforces_capacity_and_closed_periods_on_the_server(): void
    {
        $actor = $this->user('Administrador');
        [$service, $finding] = $this->finding($actor);
        app(MaintenanceFindingEvidenceUpload::class)->upload($actor, $service->id, $finding->id, [UploadedFile::fake()->image('uno.jpg')]);

        $this->expectValidation('photos', fn (): mixed => app(MaintenanceFindingEvidenceUpload::class)->upload($actor, $service->id, $finding->id, [
            UploadedFile::fake()->image('dos.jpg'), UploadedFile::fake()->image('tres.jpg'),
        ]));
        $finding->period->update(['status' => MaintenancePeriodStatus::Submitted]);
        $this->expectValidation('photos', fn (): mixed => app(MaintenanceFindingEvidenceUpload::class)->upload($actor, $service->id, $finding->id, [UploadedFile::fake()->image('enviada.jpg')]));
        $finding->period->update(['status' => MaintenancePeriodStatus::Closed]);
        $this->expectValidation('photos', fn (): mixed => app(MaintenanceFindingEvidenceUpload::class)->upload($actor, $service->id, $finding->id, [UploadedFile::fake()->image('cerrada.jpg')]));
        $this->assertSame(1, $finding->evidences()->count());
    }

    public function test_authorized_users_can_read_private_finding_evidence_but_foreign_supervisors_cannot(): void
    {
        $actor = $this->user('Administrador');
        [$service, $finding] = $this->finding($actor);
        $evidence = app(MaintenanceFindingEvidenceUpload::class)->upload($actor, $service->id, $finding->id, [UploadedFile::fake()->image('privada.jpg')])->sole();

        $this->actingAs($actor)->get(route('maintenance-finding-evidences.show', $evidence))->assertOk()->assertHeader('content-type', 'image/webp');
        $this->actingAs($actor)->get(route('maintenance-finding-evidences.thumbnail', $evidence))->assertOk()->assertHeader('content-type', 'image/webp');
        $this->actingAs($this->user('Supervisor'))->get(route('maintenance-finding-evidences.show', $evidence))->assertForbidden();
    }

    public function test_unauthenticated_users_are_redirected_before_a_private_finding_photo_is_served(): void
    {
        $actor = $this->user('Administrador');
        [$service, $finding] = $this->finding($actor);
        $evidence = app(MaintenanceFindingEvidenceUpload::class)->upload($actor, $service->id, $finding->id, [UploadedFile::fake()->image('privada.jpg')])->sole();

        $this->get(route('maintenance-finding-evidences.show', $evidence))->assertRedirect(route('filament.admin.auth.login'));
    }

    public function test_resolution_preserves_finding_evidence_and_its_private_access(): void
    {
        $actor = $this->user('Administrador');
        [$service, $finding] = $this->finding($actor);
        $evidence = app(MaintenanceFindingEvidenceUpload::class)->upload($actor, $service->id, $finding->id, [UploadedFile::fake()->image('privada.jpg')])->sole();

        app(MaintenanceFindingCapture::class)->resolve($actor, $service->id, $finding->id);

        $this->assertSame($evidence->id, $finding->evidences()->sole()->id);
        $this->actingAs($actor)->get(route('maintenance-finding-evidences.show', $evidence))->assertOk()->assertHeader('content-type', 'image/webp');
    }

    public function test_missing_private_finding_photo_returns_not_found_to_an_authorized_user(): void
    {
        $actor = $this->user('Administrador');
        [$service, $finding] = $this->finding($actor);
        $evidence = app(MaintenanceFindingEvidenceUpload::class)->upload($actor, $service->id, $finding->id, [UploadedFile::fake()->image('ausente.jpg')])->sole();
        Storage::disk('finding-evidence')->delete($evidence->path);

        $this->actingAs($actor)->get(route('maintenance-finding-evidences.show', $evidence))->assertNotFound();
    }

    public function test_assigned_supervisor_can_upload_only_to_its_authorized_service(): void
    {
        $supervisor = $this->user('Supervisor');
        [$service, $period] = $this->context();
        MaintenanceServiceSupervisor::factory()->forSupervisor($supervisor)->for($service, 'service')->create(['start_date' => '2026-12-01', 'end_date' => '2026-12-15']);
        $finding = app(MaintenanceFindingCapture::class)->create($supervisor, $service->id, [
            'maintenance_period_id' => $period->id,
            'detected_at' => '2026-12-10',
            'description' => 'Hallazgo autorizado.',
        ]);

        $evidence = app(MaintenanceFindingEvidenceUpload::class)->upload($supervisor, $service->id, $finding->id, [UploadedFile::fake()->image('supervisor.jpg')])->sole();
        $this->assertSame($supervisor->id, $evidence->uploaded_by);

        $this->expectException(AuthorizationException::class);
        app(MaintenanceFindingEvidenceUpload::class)->upload($this->user('Supervisor'), $service->id, $finding->id, [UploadedFile::fake()->image('ajena.jpg')]);
    }

    /** @return array{MaintenanceService, MaintenanceFinding} */
    private function finding(User $actor): array
    {
        [$service, $period] = $this->context();

        return [$service, app(MaintenanceFindingCapture::class)->create($actor, $service->id, [
            'maintenance_period_id' => $period->id,
            'detected_at' => '2026-12-10',
            'description' => 'Hallazgo de prueba.',
        ])];
    }

    /** @return array{MaintenanceService, MaintenancePeriod} */
    private function context(): array
    {
        $service = MaintenanceService::factory()->create(['status' => MaintenanceServiceStatus::Active]);
        $period = MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-12-01', 'end_date' => '2026-12-15', 'status' => MaintenancePeriodStatus::Open]);

        return [$service, $period];
    }

    private function user(string $role): User
    {
        return User::factory()->create()->assignRole($role);
    }

    /** @param \Closure(): mixed $callback */
    private function expectValidation(string $field, \Closure $callback): void
    {
        try {
            $callback();
            $this->fail('The upload accepted invalid data.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }
}
