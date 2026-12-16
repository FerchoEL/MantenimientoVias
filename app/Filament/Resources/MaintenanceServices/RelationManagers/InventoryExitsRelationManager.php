<?php

namespace App\Filament\Resources\MaintenanceServices\RelationManagers;

use App\Filament\Resources\MaintenanceServices\MaintenanceServiceResource;
use App\Filament\Resources\MaintenanceServices\Pages\EditMaintenanceService;
use App\Filament\Resources\MaintenanceServices\Pages\ViewMaintenanceService;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ViewMaintenanceService as SupervisorViewMaintenanceService;
use App\InventoryMovementType;
use App\Models\InventoryMovement;
use App\Models\MaintenanceService;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class InventoryExitsRelationManager extends RelationManager
{
    protected static string $relationship = 'inventoryExits';

    protected static ?string $title = 'Salidas de inventario';

    protected static bool $isLazy = false;

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof MaintenanceService
            && in_array($pageClass, [EditMaintenanceService::class, ViewMaintenanceService::class, SupervisorViewMaintenanceService::class], true)
            && (auth()->user()?->can('maintenance.inventory.view') ?? false)
            && (auth()->user()?->can('view', $ownerRecord) ?? false);
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Historial de salidas')
            ->recordTitleAttribute('id')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with([
                'activity',
                'balance.material.unit',
                'period',
                'performer',
            ])->where('type', InventoryMovementType::Exit->value)
                ->orderByDesc('occurred_at')
                ->orderByDesc('id'))
            ->columns([
                TextColumn::make('occurred_at')->label('Fecha')->dateTime('d/m/Y')->sortable(),
                TextColumn::make('activity.concept_code')->label('Actividad')->state(function (InventoryMovement $record): string {
                    $label = trim(implode(' — ', array_filter([
                        $record->activity?->concept_code,
                        $record->activity?->concept_name,
                    ])));

                    return $label !== '' ? $label : "Actividad #{$record->maintenance_activity_id}";
                })->wrap(),
                TextColumn::make('balance.material.code')->label('Código KP')->searchable(),
                TextColumn::make('balance.material.name')->label('Material')->wrap(),
                TextColumn::make('quantity')->label('Cantidad utilizada')->numeric(decimalPlaces: 3),
                TextColumn::make('balance.material.unit.symbol')->label('Unidad'),
                TextColumn::make('period.start_date')->label('Periodo')->formatStateUsing(fn (mixed $state, InventoryMovement $record): string => $record->period->start_date->format('d/m/Y').' – '.$record->period->end_date->format('d/m/Y')),
                TextColumn::make('performer.name')->label('Registró'),
                TextColumn::make('reason')->label('Observaciones')->wrap()->placeholder('Sin observaciones'),
            ])
            ->headerActions([
                MaintenanceServiceResource::inventoryExitAction($this->getOwnerRecord()),
            ])
            ->recordActions([])
            ->toolbarActions([])
            ->defaultSort('occurred_at', 'desc');
    }
}
