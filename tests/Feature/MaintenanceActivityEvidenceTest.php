<?php

namespace Tests\Feature;

use App\MaintenanceActivityEvidencePath;
use App\Models\MaintenanceActivity;
use App\Models\MaintenanceActivityEvidence;
use App\Models\MaintenanceActivityProgress;
use App\Models\MaintenancePeriod;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\DatabaseTestCase;

class MaintenanceActivityEvidenceTest extends DatabaseTestCase
{
    public function test_migration_creates_the_expected_evidence_structure(): void
    {
        $this->assertTrue(Schema::hasTable('maintenance_activity_evidences'));
        $this->assertTrue(Schema::hasColumns('maintenance_activity_evidences', [
            'maintenance_activity_id',
            'maintenance_activity_progress_id',
            'uploaded_by',
            'disk',
            'path',
            'original_name',
            'mime_type',
            'size_bytes',
            'width',
            'height',
            'sort_order',
        ]));
    }

    public function test_evidence_relates_to_its_activity_progress_and_uploader(): void
    {
        $activity = $this->activity();
        $progress = $this->progress($activity);
        $uploader = User::factory()->create();
        $evidence = $this->evidence($progress, $uploader, ['disk' => 'gcs']);

        $this->assertSame($activity->id, $evidence->activity->id);
        $this->assertSame($progress->id, $evidence->progress->id);
        $this->assertSame($uploader->id, $evidence->uploadedBy->id);
        $this->assertSame('gcs', $evidence->disk);
        $this->assertSame([$evidence->id], $activity->evidences()->pluck('id')->all());
        $this->assertSame([$evidence->id], $progress->evidences()->pluck('id')->all());
    }

    public function test_activity_and_progress_must_be_compatible(): void
    {
        $activity = $this->activity();
        $progress = $this->progress($this->activity());

        try {
            MaintenanceActivityEvidence::factory()
                ->forProgress($progress)
                ->create(['maintenance_activity_id' => $activity->id]);
            $this->fail('Accepted an evidence progress from another activity.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('maintenance_activity_progress_id', $exception->errors());
        }
    }

    public function test_foreign_keys_reject_nonexistent_references(): void
    {
        $this->expectException(QueryException::class);

        DB::table('maintenance_activity_evidences')->insert([
            'maintenance_activity_id' => 999999,
            'maintenance_activity_progress_id' => 999999,
            'uploaded_by' => 999999,
            'disk' => 'local',
            'path' => 'maintenance/services/1/activities/1/progress/1/550e8400-e29b-41d4-a716-446655440000.jpg',
            'original_name' => 'evidencia.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 1024,
            'width' => 640,
            'height' => 480,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_progress_accepts_multiple_evidences_and_an_activity_accepts_different_progresses(): void
    {
        $activity = $this->activity();
        $firstProgress = $this->progress($activity, '2026-12-02');
        $secondProgress = $this->progress($activity, '2026-12-03');
        $uploader = User::factory()->create();

        $first = $this->evidence($firstProgress, $uploader, ['sort_order' => 1]);
        $second = $this->evidence($firstProgress, $uploader, ['sort_order' => 2]);
        $third = $this->evidence($secondProgress, $uploader, ['sort_order' => 3]);

        $this->assertSame([$first->id, $second->id], $firstProgress->evidences()->pluck('id')->all());
        $this->assertSame([$first->id, $second->id, $third->id], $activity->evidences()->pluck('id')->all());
    }

    public function test_a_stored_object_cannot_belong_to_multiple_evidences(): void
    {
        $progress = $this->progress($this->activity());
        $uploader = User::factory()->create();
        $first = $this->evidence($progress, $uploader);

        $this->expectException(QueryException::class);
        DB::table('maintenance_activity_evidences')->insert([
            'maintenance_activity_id' => $progress->maintenance_activity_id,
            'maintenance_activity_progress_id' => $progress->id,
            'uploaded_by' => $uploader->id,
            'disk' => $first->disk,
            'path' => $first->path,
            'original_name' => 'duplicada.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 1024,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_evidence_paths_use_internal_identifiers_and_never_the_original_name(): void
    {
        $activity = $this->activity();
        $progress = $this->progress($activity);
        $paths = new MaintenanceActivityEvidencePath;
        $originalName = '../../nombre-no-confiable.jpg';

        $firstPath = $paths->forProgress($progress, 'jpg');
        $secondPath = $paths->forProgress($progress, 'jpg');

        $this->assertSame(
            sprintf('maintenance/services/%d/activities/%d/progress/%d', $activity->maintenance_service_id, $activity->id, $progress->id),
            dirname($firstPath),
        );
        $this->assertNotSame($firstPath, $secondPath);
        $this->assertStringNotContainsString($originalName, $firstPath);
        $this->assertTrue($paths->belongsToProgress($firstPath, $progress));
        $this->assertFalse($paths->belongsToProgress('../../'.$firstPath, $progress));

        $this->expectException(InvalidArgumentException::class);
        $paths->forProgress($progress, '../jpg');
    }

    public function test_evidence_preserves_activity_status_and_execution_quantity(): void
    {
        $activity = $this->activity(['status' => 'completed', 'planned_quantity_reference' => '40.00']);
        $progress = $this->progress($activity, '2026-12-02', '12.50');

        $this->evidence($progress, User::factory()->create());

        $activity->refresh();
        $progress->refresh();

        $this->assertSame('completed', $activity->status);
        $this->assertSame('40.00', $activity->planned_quantity_reference);
        $this->assertSame('12.50', $progress->quantity);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function activity(array $attributes = []): MaintenanceActivity
    {
        return MaintenanceActivity::factory()->create($attributes);
    }

    private function progress(MaintenanceActivity $activity, string $executionDate = '2026-12-02', string $quantity = '10.00'): MaintenanceActivityProgress
    {
        $period = MaintenancePeriod::factory()
            ->for($activity->service, 'service')
            ->create(['start_date' => '2026-12-01', 'end_date' => '2026-12-15']);
        $actor = User::factory()->create();

        return MaintenanceActivityProgress::factory()
            ->for($activity, 'activity')
            ->for($period, 'period')
            ->create([
                'execution_date' => $executionDate,
                'quantity' => $quantity,
                'captured_by' => $actor->id,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function evidence(MaintenanceActivityProgress $progress, User $uploader, array $attributes = []): MaintenanceActivityEvidence
    {
        return MaintenanceActivityEvidence::factory()
            ->forProgress($progress)
            ->for($uploader, 'uploadedBy')
            ->create($attributes);
    }
}
