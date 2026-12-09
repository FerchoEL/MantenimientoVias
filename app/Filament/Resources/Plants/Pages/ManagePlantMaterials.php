<?php

namespace App\Filament\Resources\Plants\Pages;

use App\Filament\Resources\Plants\PlantResource;
use App\MaterialType;
use App\Models\Material;
use App\Models\Plant;
use App\Models\PlantMaterial;
use App\Models\User;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ManagePlantMaterials extends Page implements HasTable
{
    use InteractsWithRecord;
    use InteractsWithTable;

    protected static string $resource = PlantResource::class;

    protected string $view = 'filament.resources.plants.pages.manage-plant-materials';

    /** @var array<string, bool> */
    public array $pendingChanges = [];

    public string $viewMode = 'catalog';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->authorizeAccess();
        $this->mountInteractsWithTable();
    }

    public function hydrate(): void
    {
        $this->authorizeAccess();
    }

    public function setViewMode(string $viewMode): void
    {
        abort_unless(in_array($viewMode, ['catalog', 'enabled'], true), 404);

        $this->viewMode = $viewMode;
        $this->resetTable();
    }

    public function getTitle(): string
    {
        return 'Materiales de la Planta';
    }

    public function getBreadcrumb(): string
    {
        return 'Materiales de la Planta';
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->materialsQuery())
            ->defaultSort('code')
            ->paginated([25, 50, 100])
            ->selectCurrentPageOnly()
            ->description('Las casillas seleccionan filas para acciones masivas. El interruptor “Habilitación local” sólo cambia la disponibilidad del material en esta Planta.')
            ->emptyStateHeading($this->viewMode === 'enabled' ? 'No hay materiales habilitados para esta Planta.' : 'No hay materiales en el catálogo global.')
            ->emptyStateDescription('Ajusta los filtros o la búsqueda para consultar otros materiales.')
            ->columns([
                ToggleColumn::make('local_enabled')
                    ->label('Habilitación local')
                    ->getStateUsing(fn (Material $record): bool => $this->desiredStateFor($record))
                    ->disabled(fn (Material $record): bool => ! $record->is_active && ! $this->desiredStateFor($record))
                    ->updateStateUsing(function (bool $state, Material $record): bool {
                        $this->queueChange($record, $state);

                        return $state;
                    }),
                TextColumn::make('code')->label('Código KP')->searchable()->sortable(),
                TextColumn::make('name')->label('Descripción')->searchable()->sortable()->wrap(),
                TextColumn::make('materialGroup.name')->label('Grupo')->badge()->sortable(),
                TextColumn::make('type')->label('Tipo')->badge()->sortable(),
                TextColumn::make('unit.name')->label('Unidad')->sortable(),
                TextColumn::make('global_status')
                    ->label('Estado global')
                    ->state(fn (Material $record): string => $record->is_active ? 'Activo' : 'Globalmente inactivo')
                    ->badge()
                    ->color(fn (Material $record): string => $record->is_active ? 'success' : 'danger'),
                TextColumn::make('local_status')
                    ->label('Estado local')
                    ->state(fn (Material $record): string => $this->localStatusFor($record))
                    ->badge()
                    ->color(fn (Material $record): string => match ($this->localStatusFor($record)) {
                        'Habilitado' => 'success',
                        'Deshabilitado' => 'warning',
                        default => 'gray',
                    }),
            ])
            ->filters([
                SelectFilter::make('material_group_id')->label('Grupo')->relationship('materialGroup', 'name'),
                SelectFilter::make('type')->label('Tipo')->options(MaterialType::class),
                SelectFilter::make('is_active')->label('Estado global')->options([true => 'Activo', false => 'Inactivo']),
                SelectFilter::make('local_status')
                    ->label('Estado local')
                    ->options(['enabled' => 'Habilitado', 'disabled' => 'No habilitado'])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'enabled' => $this->applyIntendedLocalStatus($query, true),
                            'disabled' => $this->applyIntendedLocalStatus($query, false),
                            default => $query,
                        };
                    }),
            ])
            ->toolbarActions([
                BulkAction::make('enableSelected')
                    ->label('Habilitar seleccionados de esta página')
                    ->action(fn (Collection $records): mixed => $this->queueMany($records, true)),
                BulkAction::make('disableSelected')
                    ->label('Deshabilitar seleccionados de esta página')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->action(fn (Collection $records): mixed => $this->queueMany($records, false)),
            ]);
    }

    public function saveChanges(): void
    {
        $plant = $this->operationalPlant();
        $user = $this->currentUser();
        $changes = $this->normalizedChanges();

        if ($changes === []) {
            return;
        }

        $materials = Material::query()->whereKey(array_keys($changes))->get()->keyBy('id');

        if ($materials->count() !== count($changes)) {
            throw ValidationException::withMessages(['pendingChanges' => 'La selección contiene materiales que no existen.']);
        }

        foreach ($changes as $materialId => $shouldEnable) {
            if ($shouldEnable && ! $materials->get($materialId)->is_active) {
                throw ValidationException::withMessages(['pendingChanges' => 'No se pueden habilitar materiales globalmente inactivos.']);
            }
        }

        DB::transaction(function () use ($plant, $user, $changes, $materials): void {
            $associations = PlantMaterial::query()
                ->where('plant_id', $plant->id)
                ->whereIn('material_id', array_keys($changes))
                ->lockForUpdate()
                ->get()
                ->keyBy('material_id');

            foreach ($changes as $materialId => $shouldEnable) {
                $material = $materials->get($materialId);
                $association = $associations->get($materialId);

                if ($shouldEnable) {
                    PlantMaterial::enable($user, $plant, $material);
                } elseif ($association?->is_enabled) {
                    PlantMaterial::disable($user, $association);
                }
            }
        });

        $this->pendingChanges = [];
        $this->resetTable();

        Notification::make()->title('Cambios de materiales guardados')->success()->send();
    }

    public function discardChanges(): void
    {
        $this->authorizeAccess();
        $this->pendingChanges = [];
        $this->resetTable();
    }

    /** @return array{plant: Plant, totalMaterials: int, enabledMaterials: int, disabledMaterials: int} */
    public function getViewData(): array
    {
        $plant = $this->operationalPlant();

        return [
            'plant' => $plant,
            'totalMaterials' => Material::query()->count(),
            'enabledMaterials' => PlantMaterial::query()->where('plant_id', $plant->id)->where('is_enabled', true)->count(),
            'disabledMaterials' => PlantMaterial::query()->where('plant_id', $plant->id)->where('is_enabled', false)->count(),
        ];
    }

    public function enablingChangesCount(): int
    {
        return count(array_filter($this->normalizedChanges()));
    }

    public function disablingChangesCount(): int
    {
        return count($this->normalizedChanges()) - $this->enablingChangesCount();
    }

    public function changesSummary(): string
    {
        return sprintf(
            'Se habilitarán %d materiales y se deshabilitarán %d. Sólo se aplicarán estas diferencias explícitas.',
            $this->enablingChangesCount(),
            $this->disablingChangesCount(),
        );
    }

    private function authorizeAccess(): void
    {
        Gate::authorize('manageMaterials', $this->getRecord());
    }

    private function queueChange(Material $material, bool $shouldEnable): void
    {
        $this->operationalPlant();

        if ($shouldEnable && ! $material->is_active) {
            throw ValidationException::withMessages(['pendingChanges' => 'No se pueden habilitar materiales globalmente inactivos.']);
        }

        $key = (string) $material->id;

        if ($shouldEnable === $this->persistedStateFor($material)) {
            unset($this->pendingChanges[$key]);
        } else {
            $this->pendingChanges[$key] = $shouldEnable;
        }
    }

    private function queueMany(Collection $materials, bool $shouldEnable): void
    {
        foreach ($materials as $material) {
            if ($material instanceof Material && ($material->is_active || ! $shouldEnable)) {
                $this->queueChange($material, $shouldEnable);
            }
        }

        $this->deselectAllTableRecords();
    }

    private function desiredStateFor(Material $material): bool
    {
        return $this->pendingChanges[(string) $material->id] ?? $this->persistedStateFor($material);
    }

    private function persistedStateFor(Material $material): bool
    {
        return (bool) $material->plantMaterials->first()?->is_enabled;
    }

    private function localStatusFor(Material $material): string
    {
        if (! $material->plantMaterials->first()) {
            return $this->desiredStateFor($material) ? 'Habilitado' : 'No agregado';
        }

        return $this->desiredStateFor($material) ? 'Habilitado' : 'Deshabilitado';
    }

    /** @return array<int, bool> */
    private function normalizedChanges(): array
    {
        $changes = [];

        foreach ($this->pendingChanges as $materialId => $shouldEnable) {
            if (! filter_var($shouldEnable, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) && $shouldEnable !== false) {
                throw ValidationException::withMessages(['pendingChanges' => 'Los cambios pendientes no son válidos.']);
            }

            if (! ctype_digit((string) $materialId)) {
                throw ValidationException::withMessages(['pendingChanges' => 'La selección contiene un identificador inválido.']);
            }

            $changes[(int) $materialId] = (bool) $shouldEnable;
        }

        return $changes;
    }

    private function materialsQuery(): Builder
    {
        $plantId = $this->getRecord()->getKey();

        return Material::query()
            ->with(['materialGroup', 'unit', 'plantMaterials' => fn ($query) => $query->where('plant_id', $plantId)])
            ->when($this->viewMode === 'enabled', fn (Builder $query): Builder => $this->applyIntendedLocalStatus($query, true));
    }

    private function applyIntendedLocalStatus(Builder $query, bool $isEnabled): Builder
    {
        $plantId = $this->getRecord()->getKey();
        $pendingEnables = $this->pendingIdsFor(true);
        $pendingDisables = $this->pendingIdsFor(false);

        if ($isEnabled) {
            return $query->where(function (Builder $query) use ($plantId, $pendingDisables, $pendingEnables): void {
                $query->where(function (Builder $query) use ($plantId, $pendingDisables): void {
                    $query->whereHas('plantMaterials', fn (Builder $associations): Builder => $associations->where('plant_id', $plantId)->where('is_enabled', true));

                    if ($pendingDisables !== []) {
                        $query->whereKeyNot($pendingDisables);
                    }
                });

                if ($pendingEnables !== []) {
                    $query->orWhereKey($pendingEnables);
                }
            });
        }

        return $query
            ->where(function (Builder $query) use ($plantId, $pendingDisables): void {
                $query->whereDoesntHave('plantMaterials', fn (Builder $associations): Builder => $associations->where('plant_id', $plantId)->where('is_enabled', true));

                if ($pendingDisables !== []) {
                    $query->orWhereKey($pendingDisables);
                }
            })
            ->when($pendingEnables !== [], fn (Builder $query): Builder => $query->whereKeyNot($pendingEnables));
    }

    /** @return array<int> */
    private function pendingIdsFor(bool $shouldEnable): array
    {
        return collect($this->pendingChanges)
            ->filter(fn ($state): bool => $state === $shouldEnable)
            ->keys()
            ->filter(fn (string $materialId): bool => ctype_digit($materialId))
            ->map(fn (string $materialId): int => (int) $materialId)
            ->all();
    }

    private function operationalPlant(): Plant
    {
        /** @var Plant $plant */
        $plant = Plant::query()->with('client')->findOrFail($this->getRecord()->getKey());
        Gate::authorize('manageMaterials', $plant);

        if (! $plant->active || ! $plant->client->active) {
            throw ValidationException::withMessages(['plant' => 'La Planta y su cliente deben estar activos para administrar materiales.']);
        }

        return $plant;
    }

    private function currentUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
