<?php

namespace App\Filament\Resources\MaintenanceServices\RelationManagers;

use App\Filament\Resources\MaintenanceServices\Pages\EditMaintenanceService;
use App\Filament\Resources\MaintenanceServices\Pages\ViewMaintenanceService;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ViewMaintenanceService as SupervisorViewMaintenanceService;
use App\MaterialType;
use App\Models\MaintenanceService;
use App\Models\ServiceMaterialBalance;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ServiceMaterialBalancesRelationManager extends RelationManager
{
    protected static string $relationship = 'serviceMaterialBalances';

    protected static ?string $title = 'Existencias actuales';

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
            ->heading('Existencias actuales del Servicio')
            ->recordTitleAttribute('id')
            ->modifyQueryUsing(fn ($query) => $query->with('material.unit')->orderBy('material_id'))
            ->columns([
                TextColumn::make('material.code')->label('Código')->searchable()->sortable(),
                TextColumn::make('material.name')->label('Material')->searchable()->wrap(),
                TextColumn::make('material.type')->label('Tipo')->formatStateUsing(fn (MaterialType|string $state): string => ($state instanceof MaterialType ? $state : MaterialType::from($state))->getLabel())->badge(),
                TextColumn::make('material.unit.symbol')->label('Unidad')->placeholder('—'),
                TextColumn::make('quantity')->label('Existencia')->numeric(decimalPlaces: 3)->sortable(),
                TextColumn::make('minimum_quantity')->label('Mínimo')->numeric(decimalPlaces: 3)->placeholder('Sin mínimo')->sortable(),
                TextColumn::make('status')
                    ->label('Estado')
                    ->state(fn (ServiceMaterialBalance $record): string => $record->inventoryWarning() !== null
                        ? ($record->quantity === '0.000' ? 'Agotado' : 'Bajo mínimo')
                        : 'Normal')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Agotado' => 'danger',
                        'Bajo mínimo' => 'warning',
                        default => 'success',
                    }),
            ])
            ->recordActions([])
            ->toolbarActions([])
            ->defaultSort('material_id');
    }
}
