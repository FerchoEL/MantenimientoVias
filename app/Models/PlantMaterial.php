<?php

namespace App\Models;

use Database\Factories\PlantMaterialFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

#[Fillable(['plant_id', 'material_id', 'is_enabled'])]
class PlantMaterial extends Model
{
    /** @use HasFactory<PlantMaterialFactory> */
    use HasFactory;

    protected $attributes = [
        'is_enabled' => true,
    ];

    protected static function booted(): void
    {
        static::saving(function (PlantMaterial $plantMaterial): void {
            Validator::make($plantMaterial->getAttributes(), [
                'plant_id' => ['required', 'integer', 'exists:plants,id'],
                'material_id' => ['required', 'integer', 'exists:materials,id'],
                'is_enabled' => ['required', 'boolean'],
            ], [
                'plant_id.required' => 'La Planta es obligatoria.',
                'plant_id.exists' => 'La Planta seleccionada no existe.',
                'material_id.required' => 'El material es obligatorio.',
                'material_id.exists' => 'El material seleccionado no existe.',
            ])->validate();

            if ($plantMaterial->exists && ($plantMaterial->isDirty('plant_id') || $plantMaterial->isDirty('material_id'))) {
                throw ValidationException::withMessages([
                    'plant_material' => 'No se puede cambiar la Planta ni el material de una habilitación existente.',
                ]);
            }

            if ((! $plantMaterial->exists || ($plantMaterial->isDirty('is_enabled') && $plantMaterial->is_enabled))
                && ! Material::query()->active()->whereKey($plantMaterial->material_id)->exists()) {
                throw ValidationException::withMessages([
                    'material_id' => 'Sólo se pueden habilitar materiales globales activos.',
                ]);
            }
        });

        static::deleting(function (): void {
            throw ValidationException::withMessages([
                'plant_material' => 'No se pueden eliminar habilitaciones de materiales por Planta; se deben deshabilitar.',
            ]);
        });
    }

    public static function enable(User $user, Plant $plant, Material $material): self
    {
        Gate::forUser($user)->authorize('manageMaterials', $plant);

        return DB::transaction(function () use ($plant, $material): self {
            $lockedMaterial = Material::query()->whereKey($material->getKey())->lockForUpdate()->first();

            if ($lockedMaterial === null) {
                throw ValidationException::withMessages([
                    'material_id' => 'El material seleccionado no existe.',
                ]);
            }

            if (! $lockedMaterial->is_active) {
                throw ValidationException::withMessages([
                    'material_id' => 'Sólo se pueden habilitar materiales globales activos.',
                ]);
            }

            $plantMaterial = static::query()
                ->where('plant_id', $plant->getKey())
                ->where('material_id', $lockedMaterial->getKey())
                ->lockForUpdate()
                ->first();

            if ($plantMaterial === null) {
                return static::query()->create([
                    'plant_id' => $plant->getKey(),
                    'material_id' => $lockedMaterial->getKey(),
                    'is_enabled' => true,
                ]);
            }

            if (! $plantMaterial->is_enabled) {
                $plantMaterial->update(['is_enabled' => true]);
            }

            return $plantMaterial;
        });
    }

    public static function disable(User $user, self $plantMaterial): self
    {
        Gate::forUser($user)->authorize('manageMaterials', $plantMaterial->plant);

        if ($plantMaterial->is_enabled) {
            $plantMaterial->update(['is_enabled' => false]);
        }

        return $plantMaterial;
    }

    /** @return BelongsTo<Plant, $this> */
    public function plant(): BelongsTo
    {
        return $this->belongsTo(Plant::class);
    }

    /** @return BelongsTo<Material, $this> */
    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    #[Scope]
    protected function availableFor(Builder $query, Plant $plant): Builder
    {
        return $query
            ->where('plant_id', $plant->getKey())
            ->where('is_enabled', true)
            ->whereHas('material', fn (Builder $materialQuery): Builder => $materialQuery->active());
    }

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean'];
    }
}
