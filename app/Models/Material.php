<?php

namespace App\Models;

use App\MaterialType;
use Database\Factories\MaterialFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

#[Fillable(['code', 'name', 'material_group_id', 'type', 'unit_id', 'is_active'])]
class Material extends Model
{
    /** @use HasFactory<MaterialFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (Material $material): void {
            $material->code = Str::upper(trim((string) $material->code));
            $material->name = trim((string) $material->name);

            Validator::make($material->getAttributes(), [
                'code' => ['required', 'string', 'max:30'],
                'name' => ['required', 'string', 'max:160'],
                'material_group_id' => ['required', 'integer', 'exists:material_groups,id'],
                'type' => ['required', Rule::enum(MaterialType::class)],
                'unit_id' => ['required', 'integer', 'exists:maintenance_units,id'],
                'is_active' => ['required', 'boolean'],
            ], [
                'code.required' => 'El código KP es obligatorio.',
                'name.required' => 'La descripción del material es obligatoria.',
                'unit_id.required' => 'La unidad de inventario es obligatoria.',
                'unit_id.exists' => 'La unidad de inventario seleccionada no existe.',
                'material_group_id.required' => 'El grupo de material es obligatorio.',
                'material_group_id.exists' => 'El grupo de material seleccionado no existe.',
            ])->validate();

            if ($material->exists && $material->isDirty('code')) {
                throw ValidationException::withMessages([
                    'code' => 'El código KP no puede modificarse después del alta.',
                ]);
            }

            if ($material->isDirty('unit_id')
                && ! MaintenanceUnit::query()->whereKey($material->unit_id)->where('active', true)->exists()) {
                throw ValidationException::withMessages([
                    'unit_id' => 'La unidad de inventario debe estar activa para una nueva asignación.',
                ]);
            }

            if ($material->isDirty('material_group_id')
                && ! MaterialGroup::query()->whereKey($material->material_group_id)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages([
                    'material_group_id' => 'El grupo de material debe estar activo para una nueva asignación.',
                ]);
            }
        });

        static::deleting(function (): void {
            throw ValidationException::withMessages([
                'material' => 'No se pueden eliminar materiales; se debe conservar su histórico.',
            ]);
        });
    }

    /** @return BelongsTo<MaintenanceUnit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(MaintenanceUnit::class, 'unit_id');
    }

    /** @return BelongsTo<MaterialGroup, $this> */
    public function materialGroup(): BelongsTo
    {
        return $this->belongsTo(MaterialGroup::class);
    }

    /** @return HasMany<PlantMaterial, $this> */
    public function plantMaterials(): HasMany
    {
        return $this->hasMany(PlantMaterial::class);
    }

    public function serviceMaterialBalances(): HasMany
    {
        return $this->hasMany(ServiceMaterialBalance::class);
    }

    public function inventoryLiftingLines(): HasMany
    {
        return $this->hasMany(InventoryLiftingLine::class);
    }

    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    protected function casts(): array
    {
        return [
            'type' => MaterialType::class,
            'is_active' => 'boolean',
        ];
    }
}
