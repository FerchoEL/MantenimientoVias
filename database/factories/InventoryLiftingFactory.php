<?php

namespace Database\Factories;

use App\InventoryLiftingStatus;
use App\Models\InventoryLifting;
use App\Models\MaintenanceService;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InventoryLifting>
 */
class InventoryLiftingFactory extends Factory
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
            'created_by' => User::factory(),
            'status' => InventoryLiftingStatus::Draft,
            'counted_at' => now()->toDateString(),
            'revision' => 1,
            'draft_version' => 1,
            'observations' => null,
        ];
    }
}
