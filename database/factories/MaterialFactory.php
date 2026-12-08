<?php

namespace Database\Factories;

use App\MaterialType;
use App\Models\MaintenanceUnit;
use App\Models\Material;
use App\Models\MaterialGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Material>
 */
class MaterialFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'KP'.fake()->unique()->numerify('###'),
            'name' => fake()->sentence(3),
            'material_group_id' => MaterialGroup::factory(),
            'type' => fake()->randomElement(MaterialType::cases()),
            'unit_id' => MaintenanceUnit::factory(),
            'is_active' => true,
        ];
    }
}
