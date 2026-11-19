<?php

namespace Database\Factories;

use App\Models\MaintenanceActivityConcept;
use App\Models\MaintenanceService;
use App\Models\MaintenanceUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class MaintenanceWorkProgramItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'maintenance_service_id' => MaintenanceService::factory(),
            'maintenance_activity_concept_id' => MaintenanceActivityConcept::factory(),
            'maintenance_unit_id' => MaintenanceUnit::factory(),
            'quantity' => '150.00',
            'sort_order' => 0,
            'created_by' => User::factory(),
            'updated_by' => User::factory(),
        ];
    }
}
