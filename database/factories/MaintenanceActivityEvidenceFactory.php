<?php

namespace Database\Factories;

use App\MaintenanceActivityEvidencePath;
use App\Models\MaintenanceActivity;
use App\Models\MaintenanceActivityEvidence;
use App\Models\MaintenanceActivityProgress;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MaintenanceActivityEvidence>
 */
class MaintenanceActivityEvidenceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'maintenance_activity_id' => MaintenanceActivity::factory(),
            'maintenance_activity_progress_id' => MaintenanceActivityProgress::factory(),
            'uploaded_by' => User::factory(),
            'disk' => 'local',
            'path' => 'maintenance/services/1/activities/1/progress/1/'.Str::uuid().'.jpg',
            'original_name' => 'evidencia.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 1024,
            'width' => 640,
            'height' => 480,
            'sort_order' => 0,
        ];
    }

    public function forProgress(MaintenanceActivityProgress $progress): static
    {
        return $this->state(fn (array $attributes): array => [
            'maintenance_activity_id' => $progress->maintenance_activity_id,
            'maintenance_activity_progress_id' => $progress->getKey(),
            'path' => (new MaintenanceActivityEvidencePath)->forProgress($progress, 'jpg'),
        ]);
    }
}
