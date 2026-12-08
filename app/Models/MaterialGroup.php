<?php

namespace App\Models;

use Database\Factories\MaterialGroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

#[Fillable(['name', 'is_active'])]
class MaterialGroup extends Model
{
    /** @use HasFactory<MaterialGroupFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (MaterialGroup $materialGroup): void {
            $materialGroup->name = trim((string) $materialGroup->name);

            Validator::make($materialGroup->getAttributes(), [
                'name' => ['required', 'string', 'max:100'],
                'is_active' => ['required', 'boolean'],
            ], [
                'name.required' => 'El nombre del grupo es obligatorio.',
            ])->validate();

            if (! $materialGroup->isDirty('name')) {
                return;
            }

            $matchingName = static::query()
                ->whereRaw('LOWER(name) = ?', [Str::lower($materialGroup->name)]);

            if ($materialGroup->exists) {
                $matchingName->whereKeyNot($materialGroup->getKey());
            }

            if ($matchingName->exists()) {
                throw ValidationException::withMessages([
                    'name' => 'Ya existe un grupo de material con ese nombre.',
                ]);
            }
        });

        static::deleting(function (): void {
            throw ValidationException::withMessages([
                'material_group' => 'No se pueden eliminar grupos de materiales; se debe conservar su histórico.',
            ]);
        });
    }

    /** @return HasMany<Material, $this> */
    public function materials(): HasMany
    {
        return $this->hasMany(Material::class);
    }

    #[Scope]
    protected function activeOrdered(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('name');
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
