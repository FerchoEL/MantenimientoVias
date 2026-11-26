<?php

namespace Tests\Feature;

use App\Models\MaintenanceActivity;
use App\Models\MaintenanceActivityEvent;
use App\Models\MaintenanceActivityProgress;
use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\MaintenanceWorkProgramItem;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Tests\DatabaseTestCase;

class MaintenanceActivityTest extends DatabaseTestCase
{
    private function activity(MaintenanceService $service): MaintenanceActivity
    {
        return MaintenanceActivity::factory()->for($service, 'service')->create();
    }

    public function test_activity_preserves_snapshot_and_program_item_for_its_service(): void
    {
        $service = MaintenanceService::factory()->create();
        $item = MaintenanceWorkProgramItem::factory()->for($service, 'service')->create();

        $activity = MaintenanceActivity::factory()->for($service, 'service')->create([
            'maintenance_work_program_item_id' => $item->id,
            'maintenance_activity_concept_id' => $item->maintenance_activity_concept_id,
            'maintenance_unit_id' => $item->maintenance_unit_id,
            'program_revision' => 1,
            'planned_quantity_reference' => $item->quantity,
            'program_snapshot' => ['item_id' => $item->id],
        ]);

        $this->assertSame($service->id, $activity->service->id);
        $this->assertSame($item->id, $activity->programItem?->id);
        $this->assertSame($item->concept_name, $activity->concept_name);
        $this->assertSame($item->unit_symbol, $activity->unit_symbol);
        $this->assertSame(['item_id' => $item->id], $activity->program_snapshot);
    }

    public function test_non_programmed_activity_accepts_multiple_progresses_for_its_service_periods(): void
    {
        $service = MaintenanceService::factory()->create();
        $activity = $this->activity($service);
        $firstPeriod = MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-11-05', 'end_date' => '2026-11-11']);
        $secondPeriod = MaintenancePeriod::factory()->for($service, 'service')->create(['start_date' => '2026-11-12', 'end_date' => '2026-11-18']);
        $actor = User::factory()->create();

        $first = MaintenanceActivityProgress::factory()->for($activity, 'activity')->for($firstPeriod, 'period')->create(['execution_date' => '2026-11-06', 'quantity' => '80.00', 'captured_by' => $actor->id, 'created_by' => $actor->id, 'updated_by' => $actor->id]);
        $second = MaintenanceActivityProgress::factory()->for($activity, 'activity')->for($secondPeriod, 'period')->create(['execution_date' => '2026-11-12', 'quantity' => '100.25', 'captured_by' => $actor->id, 'created_by' => $actor->id, 'updated_by' => $actor->id]);

        $this->assertNull($activity->maintenance_work_program_item_id);
        $this->assertSame(2, $activity->progresses()->count());
        $this->assertSame('80.00', $first->quantity);
        $this->assertSame('100.25', $second->quantity);
    }

    public function test_inconsistent_service_references_are_rejected_and_events_are_immutable(): void
    {
        $activity = $this->activity(MaintenanceService::factory()->create());
        $otherItem = MaintenanceWorkProgramItem::factory()->create();
        $otherPeriod = MaintenancePeriod::factory()->create();

        try {
            $activity->maintenance_work_program_item_id = $otherItem->id;
            $activity->save();
            $this->fail('Accepted a program item from another service.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('maintenance_work_program_item_id', $exception->errors());
        }

        try {
            MaintenanceActivityProgress::factory()->for($activity, 'activity')->for($otherPeriod, 'period')->create();
            $this->fail('Accepted a period from another service.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('maintenance_period_id', $exception->errors());
        }

        $period = MaintenancePeriod::factory()->for($activity->service, 'service')->create();
        $progress = MaintenanceActivityProgress::factory()->for($activity, 'activity')->for($period, 'period')->create();
        $event = MaintenanceActivityEvent::create(['maintenance_activity_id' => $activity->id, 'maintenance_activity_progress_id' => $progress->id, 'operation' => 'created', 'created_by' => User::factory()->create()->id]);

        $this->assertSame($progress->id, $event->progress?->id);
        $this->expectException(ValidationException::class);
        $event->operation = 'changed';
        $event->save();
    }

    public function test_database_restricts_deleting_activity_with_progresses(): void
    {
        $service = MaintenanceService::factory()->create();
        $activity = $this->activity($service);
        $period = MaintenancePeriod::factory()->for($service, 'service')->create();
        MaintenanceActivityProgress::factory()->for($activity, 'activity')->for($period, 'period')->create();

        $this->expectException(QueryException::class);
        $activity->delete();
    }
}
