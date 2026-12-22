<?php

namespace App\Filament\Supervisor\Resources\MaintenanceServices;

use App\Filament\Resources\MaintenanceServices\RelationManagers\ActivitiesRelationManager;
use App\Filament\Resources\MaintenanceServices\RelationManagers\FindingsRelationManager;
use App\Filament\Resources\MaintenanceServices\RelationManagers\InventoryAdjustmentsRelationManager;
use App\Filament\Resources\MaintenanceServices\RelationManagers\InventoryEntriesRelationManager;
use App\Filament\Resources\MaintenanceServices\RelationManagers\InventoryExitsRelationManager;
use App\Filament\Resources\MaintenanceServices\RelationManagers\InventoryMovementsRelationManager;
use App\Filament\Resources\MaintenanceServices\RelationManagers\ServiceMaterialBalancesRelationManager;
use App\Filament\Resources\MaintenanceServices\RelationManagers\WorkProgramItemsRelationManager;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ListHistoricalMaintenanceServices;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ListMaintenanceServices;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ManageInventoryLifting;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ViewMaintenanceService;
use App\Filament\Supervisor\Resources\MaintenanceServices\Tables\MaintenanceServicesTable;
use App\Models\MaintenanceService;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MaintenanceServiceResource extends Resource
{
    protected static ?string $model = MaintenanceService::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|\UnitEnum|null $navigationGroup = 'Operación';

    protected static ?string $navigationLabel = 'Mis servicios activos';

    protected static ?string $modelLabel = 'Servicio';

    protected static ?string $pluralModelLabel = 'Servicios';

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasRole('Supervisor', 'web')
            && (auth()->user()?->can('viewAny', MaintenanceService::class) ?? false);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user())->with('plant.client');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema;
    }

    public static function infolist(Schema $schema): Schema
    {
        return \App\Filament\Resources\MaintenanceServices\MaintenanceServiceResource::infolist($schema);
    }

    public static function table(Table $table): Table
    {
        return MaintenanceServicesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            'programa' => WorkProgramItemsRelationManager::class,
            'actividades' => ActivitiesRelationManager::class,
            'hallazgos' => FindingsRelationManager::class,
            'entradas' => InventoryEntriesRelationManager::class,
            'salidas' => InventoryExitsRelationManager::class,
            'ajustes' => InventoryAdjustmentsRelationManager::class,
            'existencias' => ServiceMaterialBalancesRelationManager::class,
            'movimientos' => InventoryMovementsRelationManager::class,
        ];
    }

    public static function getActivitiesCaptureUrl(MaintenanceService $record): string
    {
        return static::getUrl('view', [
            'record' => $record,
            'relation' => 'actividades',
            'actionComponent' => 'activities',
            'tableAction' => 'create',
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMaintenanceServices::route('/'),
            'history' => ListHistoricalMaintenanceServices::route('/historial'),
            'inventory-lifting' => ManageInventoryLifting::route('/{record}/inventario-inicial'),
            'view' => ViewMaintenanceService::route('/{record}'),
        ];
    }
}
