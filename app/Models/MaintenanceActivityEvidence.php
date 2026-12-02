<?php

namespace App\Models;

use App\MaintenanceActivityEvidencePath;
use Database\Factories\MaintenanceActivityEvidenceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

#[Fillable(['maintenance_activity_id', 'maintenance_activity_progress_id', 'uploaded_by', 'disk', 'path', 'thumbnail_path', 'original_name', 'mime_type', 'size_bytes', 'width', 'height', 'sort_order'])]
class MaintenanceActivityEvidence extends Model
{
    /** @use HasFactory<MaintenanceActivityEvidenceFactory> */
    use HasFactory;

    protected $table = 'maintenance_activity_evidences';

    protected static function booted(): void
    {
        static::saving(function (self $evidence): void {
            Validator::make($evidence->getAttributes(), [
                'maintenance_activity_id' => ['required', 'integer', 'exists:maintenance_activities,id'],
                'maintenance_activity_progress_id' => ['required', 'integer', 'exists:maintenance_activity_progresses,id'],
                'uploaded_by' => ['required', 'integer', 'exists:users,id'],
                'disk' => ['required', 'string', 'max:100'],
                'path' => ['required', 'string', 'max:512'],
                'thumbnail_path' => ['nullable', 'string', 'max:512'],
                'original_name' => ['required', 'string', 'max:255'],
                'mime_type' => ['required', 'string', 'max:100'],
                'size_bytes' => ['required', 'integer', 'min:1'],
                'width' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
                'height' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
                'sort_order' => ['required', 'integer', 'min:0', 'max:2147483647'],
            ])->validate();

            $progress = $evidence->progress()->firstOrFail();
            if ($progress->maintenance_activity_id !== $evidence->maintenance_activity_id) {
                throw ValidationException::withMessages([
                    'maintenance_activity_progress_id' => 'El avance debe pertenecer a la actividad de la evidencia.',
                ]);
            }

            if (! (new MaintenanceActivityEvidencePath)->belongsToProgress($evidence->path, $progress)) {
                throw ValidationException::withMessages([
                    'path' => 'La ruta de evidencia debe corresponder a la actividad y avance seleccionados.',
                ]);
            }
            if ($evidence->thumbnail_path !== null && ! (new MaintenanceActivityEvidencePath)->thumbnailBelongsToProgress($evidence->thumbnail_path, $progress)) {
                throw ValidationException::withMessages([
                    'thumbnail_path' => 'La ruta de miniatura debe corresponder a la actividad y avance seleccionados.',
                ]);
            }
        });

        static::deleting(function (): void {
            throw ValidationException::withMessages([
                'evidence' => 'Las evidencias de actividad no se pueden eliminar.',
            ]);
        });
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(MaintenanceActivity::class, 'maintenance_activity_id');
    }

    public function progress(): BelongsTo
    {
        return $this->belongsTo(MaintenanceActivityProgress::class, 'maintenance_activity_progress_id');
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'sort_order' => 'integer',
        ];
    }
}
