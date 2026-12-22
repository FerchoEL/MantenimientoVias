<?php

namespace App\Filament\Resources\MaintenanceServices\RelationManagers;

use App\Filament\Resources\MaintenanceServices\Pages\EditMaintenanceService;
use App\Filament\Resources\MaintenanceServices\Pages\ViewMaintenanceService;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ViewMaintenanceService as SupervisorViewMaintenanceService;
use App\InventoryMovementType;
use App\MaterialType;
use App\Models\InventoryMovement;
use App\Models\MaintenanceService;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class InventoryMovementsRelationManager extends RelationManager
{
    protected static string $relationship = 'inventoryMovements';

    protected static ?string $title = 'Movimientos de inventario';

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
        $service = $this->getOwnerRecord();

        return $table
            ->heading('Historial completo de movimientos')
            ->recordTitleAttribute('id')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with([
                'balance.material.unit',
                'period',
                'performer',
            ])->orderByDesc('occurred_at')->orderByDesc('id'))
            ->columns([
                TextColumn::make('occurred_at')->label('Fecha de operación')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('balance.material.code')->label('Código')->searchable(),
                TextColumn::make('balance.material.name')->label('Material')->searchable()->wrap(),
                TextColumn::make('balance.material.type')->label('Tipo N/R')->formatStateUsing(fn (mixed $state): string => $state instanceof MaterialType ? $state->value : (string) $state)->badge(),
                TextColumn::make('type')->label('Movimiento')->formatStateUsing(fn (InventoryMovementType|string $state): string => match ($state instanceof InventoryMovementType ? $state : InventoryMovementType::from($state)) {
                    InventoryMovementType::Initial => 'Inventario inicial',
                    InventoryMovementType::Entry => 'Entrada',
                    InventoryMovementType::Exit => 'Salida',
                    InventoryMovementType::AdjustmentIn => 'Ajuste positivo',
                    InventoryMovementType::AdjustmentOut => 'Ajuste negativo',
                })->badge(),
                TextColumn::make('quantity')->label('Cantidad')->numeric(decimalPlaces: 3),
                TextColumn::make('balance_before')->label('Saldo anterior')->numeric(decimalPlaces: 3),
                TextColumn::make('balance_after')->label('Saldo posterior')->numeric(decimalPlaces: 3),
                TextColumn::make('period.start_date')->label('Periodo')->state(fn (InventoryMovement $record): string => $record->period->start_date->format('d/m/Y').' – '.$record->period->end_date->format('d/m/Y')),
                TextColumn::make('performer.name')->label('Responsable'),
            ])
            ->filters([
                SelectFilter::make('maintenance_period_id')
                    ->label('Periodo')
                    ->options(fn (): array => $service->periods()->orderByDesc('start_date')->get()->mapWithKeys(fn ($period): array => [
                        $period->getKey() => $period->start_date->format('d/m/Y').' – '.$period->end_date->format('d/m/Y'),
                    ])->all()),
                SelectFilter::make('material')
                    ->label('Material')
                    ->options(fn (): array => $service->serviceMaterialBalances()->with('material')->get()->mapWithKeys(fn ($balance): array => [
                        $balance->material_id => $balance->material->code.' — '.$balance->material->name,
                    ])->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas('balance', fn (Builder $balanceQuery): Builder => $balanceQuery->where('material_id', $data['value']))
                        : $query),
                SelectFilter::make('type')->label('Tipo de movimiento')->options([
                    InventoryMovementType::Initial->value => 'Inventario inicial',
                    InventoryMovementType::Entry->value => 'Entrada',
                    InventoryMovementType::Exit->value => 'Salida',
                    InventoryMovementType::AdjustmentIn->value => 'Ajuste positivo',
                    InventoryMovementType::AdjustmentOut->value => 'Ajuste negativo',
                ]),
            ])
            ->recordActions([])
            ->toolbarActions([])
            ->defaultSort('occurred_at', 'desc');
    }
}
