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

class InventoryEntriesRelationManager extends RelationManager
{
    protected static string $relationship = 'inventoryEntries';

    protected static ?string $title = 'Entradas de inventario';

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
            ->heading('Historial de entradas')
            ->recordTitleAttribute('id')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with([
                'balance.material.unit',
                'period',
                'performer',
                'activity',
            ])->where('type', InventoryMovementType::Entry->value)
                ->orderByDesc('occurred_at')
                ->orderByDesc('id'))
            ->columns([
                TextColumn::make('occurred_at')->label('Fecha')->dateTime('d/m/Y')->sortable(),
                TextColumn::make('balance.material.code')->label('Código KP')->searchable(),
                TextColumn::make('balance.material.name')->label('Material')->wrap(),
                TextColumn::make('quantity')->label('Cantidad')->numeric(decimalPlaces: 3),
                TextColumn::make('balance.material.unit.symbol')->label('Unidad'),
                TextColumn::make('period.start_date')->label('Periodo')->formatStateUsing(fn (mixed $state, InventoryMovement $record): string => $record->period->start_date->format('d/m/Y').' – '.$record->period->end_date->format('d/m/Y')),
                TextColumn::make('activity.concept_name')->label('Actividad de origen')->placeholder('Entrada general')->wrap(),
                TextColumn::make('performer.name')->label('Registró'),
                TextColumn::make('reason')->label('Observaciones')->wrap()->placeholder('Sin observaciones'),
            ])
            ->headerActions([
                MaintenanceServiceResource::inventoryEntryAction($this->getOwnerRecord()),
            ])
            ->recordActions([])
            ->toolbarActions([])
            ->defaultSort('occurred_at', 'desc');
    }
}
