<?php

namespace Database\Factories;

use App\Models\MaintenanceFinding;
use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MaintenanceFinding> */
class MaintenanceFindingFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'maintenance_service_id' => null,
            'maintenance_period_id' => null,
            'detected_at' => '2026-11-06',
            'description' => fake()->sentence(),
            'created_by' => User::factory(),
            'track_id' => null,
            'track_section_id' => null,
            'track_switch_id' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (MaintenanceFinding $finding): void {
            $period = $finding->maintenance_period_id === null ? null : MaintenancePeriod::query()->find($finding->maintenance_period_id);
            if ($finding->maintenance_service_id === null && $period !== null) {
                $finding->maintenance_service_id = $period->maintenance_service_id;
            }

            if ($finding->maintenance_service_id === null) {
                $finding->maintenance_service_id = MaintenanceService::factory()->create()->id;
            }

            if ($finding->maintenance_period_id === null) {
                $finding->maintenance_period_id = MaintenancePeriod::factory()
                    ->for(MaintenanceService::query()->findOrFail($finding->maintenance_service_id), 'service')
                    ->create()->id;
            }
        });
    }
}
