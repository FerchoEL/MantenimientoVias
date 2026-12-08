<?php

namespace Database\Seeders;

use App\Models\MaterialGroup;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class MaterialGroupSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'Durmientes',
            'Riel',
            'Accesorios',
            'Elementos de Herraje',
            'Otros',
        ] as $name) {
            if (MaterialGroup::query()->whereRaw('LOWER(name) = ?', [Str::lower($name)])->exists()) {
                continue;
            }

            MaterialGroup::query()->create([
                'name' => $name,
                'is_active' => true,
            ]);
        }
    }
}
