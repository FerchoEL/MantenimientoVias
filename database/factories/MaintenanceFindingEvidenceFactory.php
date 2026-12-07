<?php

namespace Database\Factories;

use App\MaintenanceFindingEvidencePath;
use App\Models\MaintenanceFinding;
use App\Models\MaintenanceFindingEvidence;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MaintenanceFindingEvidence> */
class MaintenanceFindingEvidenceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'maintenance_finding_id' => MaintenanceFinding::factory(),
            'uploaded_by' => User::factory(),
            'disk' => 'local',
            'path' => null,
            'thumbnail_path' => null,
            'original_name' => 'hallazgo.jpg',
            'mime_type' => 'image/webp',
            'size_bytes' => 1024,
            'width' => 40,
            'height' => 20,
            'sort_order' => 0,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (MaintenanceFindingEvidence $evidence): void {
            $finding = MaintenanceFinding::query()->findOrFail($evidence->maintenance_finding_id);
            $paths = app(MaintenanceFindingEvidencePath::class);
            $path = $paths->forFinding($finding, 'webp');
            $evidence->path ??= $path;
            $evidence->thumbnail_path ??= $paths->thumbnailFor($path, $finding);
        });
    }
}
