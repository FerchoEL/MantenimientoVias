<?php

namespace Database\Factories;

use App\Models\Material;
use App\Models\Plant;
use App\Models\PlantMaterial;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlantMaterial>
 */
class PlantMaterialFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'plant_id' => Plant::factory(),
            'material_id' => Material::factory(),
            'is_enabled' => true,
        ];
    }
}
