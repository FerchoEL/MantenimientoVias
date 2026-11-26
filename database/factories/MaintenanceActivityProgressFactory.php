<?php

namespace Database\Factories;

use App\Models\MaintenanceActivity;
use App\Models\MaintenanceActivityProgress;
use App\Models\MaintenancePeriod;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MaintenanceActivityProgress>
 */
class MaintenanceActivityProgressFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'maintenance_activity_id' => MaintenanceActivity::factory(),
            'maintenance_period_id' => MaintenancePeriod::factory(),
            'execution_date' => '2026-11-06',
            'quantity' => '10.00',
            'captured_by' => User::factory(),
            'created_by' => User::factory(),
            'updated_by' => User::factory(),
        ];
    }
}
