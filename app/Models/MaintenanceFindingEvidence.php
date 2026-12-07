<?php

namespace App\Models;

use App\MaintenanceFindingEvidencePath;
use Database\Factories\MaintenanceFindingEvidenceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

#[Fillable(['maintenance_finding_id', 'uploaded_by', 'disk', 'path', 'thumbnail_path', 'original_name', 'mime_type', 'size_bytes', 'width', 'height', 'sort_order'])]
class MaintenanceFindingEvidence extends Model
{
    /** @use HasFactory<MaintenanceFindingEvidenceFactory> */
    use HasFactory;

    protected $table = 'maintenance_finding_evidences';

    protected static function booted(): void
    {
        static::saving(function (self $evidence): void {
            Validator::make($evidence->getAttributes(), [
                'maintenance_finding_id' => ['required', 'integer', 'exists:maintenance_findings,id'],
                'uploaded_by' => ['required', 'integer', 'exists:users,id'],
                'disk' => ['required', 'string', 'max:100'],
                'path' => ['required', 'string', 'max:512'],
                'thumbnail_path' => ['required', 'string', 'max:512'],
                'original_name' => ['required', 'string', 'max:255'],
                'mime_type' => ['required', 'string', 'max:100'],
                'size_bytes' => ['required', 'integer', 'min:1'],
                'width' => ['required', 'integer', 'min:1'],
                'height' => ['required', 'integer', 'min:1'],
                'sort_order' => ['required', 'integer', 'min:0'],
            ])->validate();

            $finding = $evidence->finding()->firstOrFail();
            $paths = new MaintenanceFindingEvidencePath;
            if (! $paths->belongsToFinding($evidence->path, $finding) || ! $paths->thumbnailBelongsToFinding($evidence->thumbnail_path, $finding)) {
                throw ValidationException::withMessages(['path' => 'Las rutas de evidencia deben corresponder al hallazgo seleccionado.']);
            }
        });

        static::deleting(function (): void {
            throw ValidationException::withMessages(['evidence' => 'Las evidencias de hallazgos no se pueden eliminar.']);
        });
    }

    public function finding(): BelongsTo
    {
        return $this->belongsTo(MaintenanceFinding::class, 'maintenance_finding_id');
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'width' => 'integer', 'height' => 'integer', 'sort_order' => 'integer'];
    }
}
