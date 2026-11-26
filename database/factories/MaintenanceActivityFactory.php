<?php

namespace Database\Factories;

use App\Models\MaintenanceActivity;
use App\Models\MaintenanceActivityConcept;
use App\Models\MaintenanceService;
use App\Models\MaintenanceUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MaintenanceActivity>
 */
class MaintenanceActivityFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'maintenance_service_id' => MaintenanceService::factory(),
            'maintenance_activity_concept_id' => MaintenanceActivityConcept::factory(),
            'maintenance_unit_id' => MaintenanceUnit::factory(),
            'responsible_id' => User::factory(),
            'origin' => 'programmed',
            'status' => 'pending',
            'created_by' => User::factory(),
            'updated_by' => User::factory(),
        ];
    }
}
