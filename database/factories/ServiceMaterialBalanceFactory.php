<?php

namespace Database\Factories;

use App\Models\MaintenanceService;
use App\Models\Material;
use App\Models\ServiceMaterialBalance;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ServiceMaterialBalance> */
class ServiceMaterialBalanceFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'maintenance_service_id' => MaintenanceService::factory(),
            'material_id' => Material::factory(),
            'quantity' => '0.000',
        ];
    }
}
