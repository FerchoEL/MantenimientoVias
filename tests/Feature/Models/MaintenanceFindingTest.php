<?php

namespace Tests\Feature\Models;

use App\Models\MaintenanceFinding;
use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\Plant;
use App\Models\Track;
use App\Models\TrackSection;
use App\Models\TrackSwitch;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\DatabaseTestCase;

class MaintenanceFindingTest extends DatabaseTestCase
{
    public function test_finding_preserves_detected_date_separately_from_capture_timestamp(): void
    {
        $this->travelTo(Carbon::parse('2026-12-02 10:30:00', config('app.timezone')));
        [$service, $period, $creator] = $this->context();
        $finding = MaintenanceFinding::factory()->for($service, 'service')->for($period, 'period')->for($creator, 'creator')->create([
            'detected_at' => '2026-11-30',
            'description' => 'Se detectó desgaste en el tramo.',
        ])->refresh();

        $this->assertSame('2026-11-30', $finding->detected_at->toDateString());
        $this->assertSame('2026-12-02 10:30:00', $finding->created_at->toDateTimeString());
        $this->assertTrue($finding->service->is($service));
        $this->assertTrue($finding->period->is($period));
        $this->assertTrue($finding->creator->is($creator));
        $this->assertSame([$finding->id], $service->findings()->pluck('id')->all());
        $this->assertSame([$finding->id], $period->findings()->pluck('id')->all());
        $this->assertSame([$finding->id], $creator->maintenanceFindings()->pluck('id')->all());
    }

    public function test_changing_description_does_not_replace_the_detected_date(): void
    {
        [$service, $period, $creator] = $this->context();
        $finding = MaintenanceFinding::factory()->for($service, 'service')->for($period, 'period')->for($creator, 'creator')->create(['detected_at' => '2026-11-06']);

        $finding->update(['description' => 'Descripción corregida del hallazgo.']);

        $this->assertSame('2026-11-06', $finding->fresh()->detected_at->toDateString());
    }

    public function test_finding_accepts_a_track_and_its_section_from_the_service_plant(): void
    {
        [$service, $period, $creator] = $this->context();
        $track = Track::factory()->for($service->plant)->create();
        $section = TrackSection::factory()->for($track)->create();

        $finding = MaintenanceFinding::factory()->for($service, 'service')->for($period, 'period')->for($creator, 'creator')->create([
            'track_id' => $track->id,
            'track_section_id' => $section->id,
        ]);

        $this->assertTrue($finding->track->is($track));
        $this->assertTrue($finding->section->is($section));
        $this->assertNull($finding->track_switch_id);
    }

    public function test_finding_accepts_a_track_switch_from_the_service_plant(): void
    {
        [$service, $period, $creator] = $this->context();
        $trackSwitch = TrackSwitch::factory()->for($service->plant)->create();

        $finding = MaintenanceFinding::factory()->for($service, 'service')->for($period, 'period')->for($creator, 'creator')->create([
            'track_switch_id' => $trackSwitch->id,
        ]);

        $this->assertTrue($finding->trackSwitch->is($trackSwitch));
        $this->assertNull($finding->track_id);
        $this->assertNull($finding->track_section_id);
    }

    public function test_finding_allows_an_unspecified_location_until_its_business_requirement_is_approved(): void
    {
        [$service, $period, $creator] = $this->context();
        $finding = MaintenanceFinding::factory()->for($service, 'service')->for($period, 'period')->for($creator, 'creator')->create();

        $this->assertNull($finding->track_id);
        $this->assertNull($finding->track_section_id);
        $this->assertNull($finding->track_switch_id);
    }

    public function test_finding_rejects_a_period_from_another_service(): void
    {
        [$service, , $creator] = $this->context();
        $otherPeriod = MaintenancePeriod::factory()->create();
        $finding = MaintenanceFinding::factory()->for($service, 'service')->for($otherPeriod, 'period')->for($creator, 'creator')->make();

        $this->expectValidation($finding, 'maintenance_period_id');
    }

    public function test_finding_rejects_a_detected_date_outside_its_period(): void
    {
        [$service, $period, $creator] = $this->context();
        $finding = MaintenanceFinding::factory()->for($service, 'service')->for($period, 'period')->for($creator, 'creator')->make(['detected_at' => '2026-12-01']);

        $this->expectValidation($finding, 'detected_at');
    }

    public function test_finding_rejects_incompatible_or_foreign_locations(): void
    {
        [$service, $period, $creator] = $this->context();
        $track = Track::factory()->for($service->plant)->create();
        $section = TrackSection::factory()->for($track)->create();
        $otherTrack = Track::factory()->for($service->plant)->create();
        $otherSection = TrackSection::factory()->for($otherTrack)->create();
        $foreignTrack = Track::factory()->create();
        $foreignSwitch = TrackSwitch::factory()->create();
        $trackSwitch = TrackSwitch::factory()->for($service->plant)->create();

        $this->expectValidation($this->finding($service, $period, $creator, ['track_id' => $track->id]), 'track_section_id');
        $this->expectValidation($this->finding($service, $period, $creator, ['track_section_id' => $section->id]), 'track_id');
        $this->expectValidation($this->finding($service, $period, $creator, ['track_id' => $track->id, 'track_section_id' => $section->id, 'track_switch_id' => $trackSwitch->id]), 'track_switch_id');
        $this->expectValidation($this->finding($service, $period, $creator, ['track_id' => $track->id, 'track_section_id' => $otherSection->id]), 'track_section_id');
        $this->expectValidation($this->finding($service, $period, $creator, ['track_id' => $foreignTrack->id, 'track_section_id' => TrackSection::factory()->for($foreignTrack)->create()->id]), 'track_id');
        $this->expectValidation($this->finding($service, $period, $creator, ['track_switch_id' => $foreignSwitch->id]), 'track_switch_id');
    }

    public function test_finding_rejects_invalid_required_attributes_without_saving(): void
    {
        [$service, $period, $creator] = $this->context();
        $finding = $this->finding($service, $period, $creator);
        $finding->setRawAttributes(array_replace($finding->getAttributes(), ['detected_at' => 'not-a-date']));

        $this->expectValidation($finding, 'detected_at');
        $this->assertDatabaseCount('maintenance_findings', 0);
    }

    public function test_finding_rejects_an_unknown_service_without_saving(): void
    {
        [$service, $period, $creator] = $this->context();
        $finding = $this->finding($service, $period, $creator);
        $finding->setRawAttributes(array_replace($finding->getAttributes(), ['maintenance_service_id' => 999999]));

        $this->expectValidation($finding, 'maintenance_service_id');
    }

    public function test_database_enforces_required_references_and_preserves_historical_parents(): void
    {
        [$service, $period, $creator] = $this->context();
        $attributes = $this->finding($service, $period, $creator)->getAttributes();
        $attributes['maintenance_service_id'] = null;

        try {
            DB::table('maintenance_findings')->insert($attributes);
            $this->fail('A finding without a service was saved.');
        } catch (QueryException $exception) {
            $this->assertSame('23000', $exception->errorInfo[0]);
        }

        $finding = $this->finding($service, $period, $creator);
        $finding->save();
        try {
            DB::table('maintenance_periods')->where('id', $period->id)->delete();
            $this->fail('A period with a historical finding was deleted.');
        } catch (QueryException $exception) {
            $this->assertSame('23000', $exception->errorInfo[0]);
        }
        $this->assertModelExists($finding);
        $this->assertModelExists($period);
    }

    public function test_model_refuses_finding_deletion_without_erasing_history(): void
    {
        [$service, $period, $creator] = $this->context();
        $finding = MaintenanceFinding::factory()->for($service, 'service')->for($period, 'period')->for($creator, 'creator')->create();

        try {
            $finding->delete();
            $this->fail('A historical finding was deleted.');
        } catch (ValidationException $exception) {
            $this->assertSame('No se pueden eliminar hallazgos; se debe conservar su histórico.', $exception->errors()['finding'][0]);
        }
        $this->assertModelExists($finding);
    }

    /** @return array{MaintenanceService, MaintenancePeriod, User} */
    private function context(): array
    {
        $service = MaintenanceService::factory()->for(Plant::factory())->create();
        $period = MaintenancePeriod::factory()->for($service, 'service')->create([
            'start_date' => '2026-11-05',
            'end_date' => '2026-11-30',
        ]);

        return [$service, $period, User::factory()->create()];
    }

    /** @param array<string, mixed> $attributes */
    private function finding(MaintenanceService $service, MaintenancePeriod $period, User $creator, array $attributes = []): MaintenanceFinding
    {
        return MaintenanceFinding::factory()->for($service, 'service')->for($period, 'period')->for($creator, 'creator')->make($attributes);
    }

    private function expectValidation(MaintenanceFinding $finding, string $field): void
    {
        try {
            $finding->save();
            $this->fail('An invalid finding was saved.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
        $this->assertDatabaseCount('maintenance_findings', 0);
    }
}
