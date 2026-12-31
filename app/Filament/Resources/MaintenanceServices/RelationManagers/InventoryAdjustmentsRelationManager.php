<?php

namespace App\Filament\Resources\MaintenanceServices\RelationManagers;

use App\Filament\Resources\MaintenanceServices\MaintenanceServiceResource;
use App\Filament\Resources\MaintenanceServices\Pages\EditMaintenanceService;
use App\Filament\Resources\MaintenanceServices\Pages\ViewMaintenanceService;
use App\InventoryAdjustmentRegistration;
use App\InventoryMovementType;
use App\Models\InventoryMovement;
use App\Models\MaintenanceService;
use App\Models\Material;
use App\Models\ServiceMaterialBalance;
use Brick\Math\BigDecimal;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class InventoryAdjustmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'inventoryMovements';

    protected static ?string $title = 'Ajustes de inventario';

    protected static bool $isLazy = false;

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof MaintenanceService
            && in_array($pageClass, [
                EditMaintenanceService::class,
                ViewMaintenanceService::class,
                \App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ViewMaintenanceService::class,
            ], true)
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
            ->heading('Historial de ajustes')
            ->recordTitleAttribute('id')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with([
                'balance.material.unit',
                'period',
                'performer',
            ])->whereIn('type', [
                InventoryMovementType::AdjustmentIn->value,
                InventoryMovementType::AdjustmentOut->value,
            ])->orderByDesc('occurred_at')->orderByDesc('id'))
            ->columns([
                TextColumn::make('occurred_at')->label('Fecha')->dateTime('d/m/Y')->sortable(),
                TextColumn::make('balance.material.code')->label('Código KP')->searchable(),
                TextColumn::make('balance.material.name')->label('Material')->wrap(),
                TextColumn::make('type')->label('Tipo')->formatStateUsing(fn (InventoryMovementType|string $state): string => match ($state instanceof InventoryMovementType ? $state : InventoryMovementType::from($state)) {
                    InventoryMovementType::AdjustmentIn => 'Incremento',
                    InventoryMovementType::AdjustmentOut => 'Disminución',
                    default => 'Ajuste',
                })->badge(),
                TextColumn::make('quantity')->label('Cantidad')->numeric(decimalPlaces: 3),
                TextColumn::make('balance_before')->label('Saldo anterior')->numeric(decimalPlaces: 3),
                TextColumn::make('balance_after')->label('Saldo posterior')->numeric(decimalPlaces: 3),
                TextColumn::make('balance.material.unit.symbol')->label('Unidad'),
                TextColumn::make('reason')->label('Motivo')->wrap(),
                TextColumn::make('performer.name')->label('Responsable'),
                TextColumn::make('period.start_date')->label('Periodo')->formatStateUsing(fn (mixed $state, InventoryMovement $record): string => $record->period->start_date->format('d/m/Y').' – '.$record->period->end_date->format('d/m/Y')),
            ])
            ->headerActions([
                $this->configureMinimumAction(),
                $this->registerAdjustmentAction(),
            ])
            ->recordActions([])
            ->toolbarActions([])
            ->defaultSort('occurred_at', 'desc');
    }

    private function registerAdjustmentAction(): Action
    {
        $service = $this->getOwnerRecord();

        return Action::make('registerInventoryAdjustment')
            ->label('Registrar ajuste')
            ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->color('warning')
            ->modalHeading('Registrar ajuste de inventario')
            ->modalSubmitActionLabel('Registrar ajuste')
            ->authorize(fn (): bool => $this->canAdjust($service))
            ->visible(fn (): bool => $this->canAdjust($service))
            ->schema([
                Select::make('material_id')
                    ->label('Material')
                    ->required()
                    ->searchable()
                    ->live()
                    ->getSearchResultsUsing(fn (string $search): array => Material::query()
                        ->where('is_active', true)
                        ->whereHas('serviceMaterialBalances', fn (Builder $query): Builder => $query
                            ->where('maintenance_service_id', $service->getKey()))
                        ->where(fn (Builder $query): Builder => $query
                            ->where('code', 'like', "%{$search}%")
                            ->orWhere('name', 'like', "%{$search}%"))
                        ->with('unit')
                        ->limit(50)
                        ->get()
                        ->mapWithKeys(fn (Material $material): array => [
                            $material->getKey() => $this->materialLabel($material),
                        ])->all())
                    ->getOptionLabelUsing(function (mixed $value) use ($service): ?string {
                        $material = Material::query()
                            ->where('is_active', true)
                            ->whereHas('serviceMaterialBalances', fn (Builder $query): Builder => $query
                                ->where('maintenance_service_id', $service->getKey()))
                            ->with('unit')
                            ->whereKey($value)
                            ->first();

                        return $material === null ? null : $this->materialLabel($material);
                    }),
                Placeholder::make('current_balance')
                    ->label('Existencia actual')
                    ->content(fn (Get $get): string => $this->balanceLabel($service, $get('material_id'))),
                Select::make('type')
                    ->label('Tipo de ajuste')
                    ->options([
                        InventoryMovementType::AdjustmentIn->value => 'Incremento',
                        InventoryMovementType::AdjustmentOut->value => 'Disminución',
                    ])
                    ->required()
                    ->live(),
                TextInput::make('quantity')
                    ->label('Cantidad')
                    ->numeric()
                    ->required()
                    ->step('0.001')
                    ->rules(['decimal:0,3'])
                    ->live(),
                Placeholder::make('projected_balance')
                    ->label('Efecto previsto')
                    ->content(fn (Get $get): string => $this->projectedBalanceLabel($service, $get('material_id'), $get('type'), $get('quantity'))),
                DatePicker::make('effective_date')
                    ->label('Fecha efectiva')
                    ->required()
                    ->default(now(config('app.timezone'))->toDateString()),
                Textarea::make('reason')
                    ->label('Motivo')
                    ->required()
                    ->maxLength(65535)
                    ->columnSpanFull(),
            ])
            ->action(function (array $data, Action $action) use ($service): void {
                try {
                    app(InventoryAdjustmentRegistration::class)->register(
                        auth()->user(),
                        (int) $service->getKey(),
                        (int) $data['material_id'],
                        (string) $data['type'],
                        (string) $data['quantity'],
                        (string) $data['effective_date'],
                        (string) $data['reason'],
                    );
                } catch (ValidationException $exception) {
                    MaintenanceServiceResource::notifyInventoryValidation($exception);
                    $action->halt();
                }

                Notification::make()->title('El ajuste de inventario se registró correctamente.')->success()->send();
            });
    }

    private function configureMinimumAction(): Action
    {
        $service = $this->getOwnerRecord();

        return Action::make('configureInventoryMinimum')
            ->label('Configurar mínimos')
            ->icon(Heroicon::OutlinedExclamationTriangle)
            ->authorize(fn (): bool => $this->canAdjust($service))
            ->visible(fn (): bool => $this->canAdjust($service))
            ->modalHeading('Configurar existencia mínima')
            ->modalSubmitActionLabel('Guardar mínimo')
            ->schema([
                Select::make('material_id')
                    ->label('Material con saldo en este Servicio')
                    ->required()
                    ->searchable()
                    ->live()
                    ->getSearchResultsUsing(fn (string $search): array => Material::query()
                        ->whereHas('serviceMaterialBalances', fn (Builder $query): Builder => $query
                            ->where('maintenance_service_id', $service->getKey()))
                        ->where(fn (Builder $query): Builder => $query
                            ->where('code', 'like', "%{$search}%")
                            ->orWhere('name', 'like', "%{$search}%"))
                        ->with('unit')
                        ->orderBy('code')
                        ->limit(50)
                        ->get()
                        ->mapWithKeys(fn (Material $material): array => [$material->getKey() => $this->materialLabel($material)])
                        ->all())
                    ->getOptionLabelUsing(function (mixed $value) use ($service): ?string {
                        $material = Material::query()
                            ->whereHas('serviceMaterialBalances', fn (Builder $query): Builder => $query
                                ->where('maintenance_service_id', $service->getKey()))
                            ->with('unit')
                            ->whereKey($value)
                            ->first();

                        return $material === null ? null : $this->materialLabel($material);
                    })
                    ->afterStateUpdated(function (Set $set, mixed $state) use ($service): void {
                        $minimum = ServiceMaterialBalance::query()
                            ->where('maintenance_service_id', $service->getKey())
                            ->where('material_id', $state)
                            ->value('minimum_quantity');

                        $set('minimum_quantity', $minimum);
                    }),
                TextInput::make('minimum_quantity')
                    ->label('Existencia mínima (opcional)')
                    ->numeric()
                    ->nullable()
                    ->step('0.001')
                    ->rules(['nullable', 'decimal:0,3'])
                    ->helperText('Deje vacío para desactivar la alerta de mínimo.'),
            ])
            ->action(function (array $data) use ($service): void {
                if (! $this->canAdjust($service)) {
                    abort(403);
                }

                $balance = ServiceMaterialBalance::query()
                    ->where('maintenance_service_id', $service->getKey())
                    ->where('material_id', $data['material_id'])
                    ->firstOrFail();
                $balance->minimum_quantity = filled($data['minimum_quantity'] ?? null)
                    ? (string) $data['minimum_quantity']
                    : null;
                $balance->save();

                Notification::make()->title('La existencia mínima se guardó correctamente.')->success()->send();
            });
    }

    private function canAdjust(MaintenanceService $service): bool
    {
        $user = auth()->user();

        return $user !== null
            && $user->hasRole(['Administrador', 'Jefe de supervisores'], 'web')
            && $user->can('operate', [$service, InventoryAdjustmentRegistration::PERMISSION]);
    }

    private function materialLabel(Material $material): string
    {
        return trim($material->code.' — '.$material->name.' ('.($material->unit?->symbol ?? 'sin unidad').')');
    }

    private function balanceLabel(MaintenanceService $service, mixed $materialId): string
    {
        if (! filled($materialId)) {
            return 'Seleccione un material para consultar su existencia y unidad.';
        }

        $balance = ServiceMaterialBalance::query()
            ->with('material.unit')
            ->where('maintenance_service_id', $service->getKey())
            ->where('material_id', $materialId)
            ->first();

        if ($balance === null) {
            return 'Este material no tiene saldo inicial aplicado en el Servicio.';
        }

        $label = $balance->quantity.' '.($balance->material->unit?->symbol ?? '');

        return $balance->inventoryWarning() === null
            ? $label
            : $label.' · ⚠ '.$balance->inventoryWarning();
    }

    private function projectedBalanceLabel(MaintenanceService $service, mixed $materialId, mixed $type, mixed $quantity): string
    {
        if (! filled($materialId) || ! filled($type) || ! is_numeric($quantity)) {
            return 'Seleccione material, tipo y cantidad para calcular el efecto.';
        }

        $balance = ServiceMaterialBalance::query()
            ->where('maintenance_service_id', $service->getKey())
            ->where('material_id', $materialId)
            ->value('quantity');

        if ($balance === null) {
            return 'No hay saldo aplicado para este material.';
        }

        try {
            $before = BigDecimal::of((string) $balance)->toScale(3);
            $amount = BigDecimal::of((string) $quantity)->toScale(3);

            if ($amount->compareTo(0) <= 0) {
                return 'La cantidad debe ser mayor que cero.';
            }

            $after = $type === InventoryMovementType::AdjustmentIn->value
                ? $before->plus($amount)->toScale(3)
                : $before->minus($amount)->toScale(3);
        } catch (\Throwable) {
            return 'La cantidad no tiene un formato válido para calcular el efecto.';
        }

        if ($after->compareTo(0) < 0) {
            return "El ajuste excede la existencia actual ({$before->__toString()}); no se podrá registrar.";
        }

        return $before->__toString().' → '.$after->__toString();
    }
}
