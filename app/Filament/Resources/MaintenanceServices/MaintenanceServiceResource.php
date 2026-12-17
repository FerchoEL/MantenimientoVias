<?php

namespace App\Filament\Resources\MaintenanceServices;

use App\Filament\Resources\MaintenanceServices\Pages\CreateMaintenanceService;
use App\Filament\Resources\MaintenanceServices\Pages\EditMaintenanceService;
use App\Filament\Resources\MaintenanceServices\Pages\ListMaintenanceServices;
use App\Filament\Resources\MaintenanceServices\Pages\ReviewInventoryLifting;
use App\Filament\Resources\MaintenanceServices\Pages\ViewMaintenanceService;
use App\Filament\Resources\MaintenanceServices\RelationManagers\ActivitiesRelationManager;
use App\Filament\Resources\MaintenanceServices\RelationManagers\FindingsRelationManager;
use App\Filament\Resources\MaintenanceServices\RelationManagers\InventoryAdjustmentsRelationManager;
use App\Filament\Resources\MaintenanceServices\RelationManagers\InventoryEntriesRelationManager;
use App\Filament\Resources\MaintenanceServices\RelationManagers\InventoryExitsRelationManager;
use App\Filament\Resources\MaintenanceServices\RelationManagers\SupervisorAssignmentsRelationManager;
use App\Filament\Resources\MaintenanceServices\RelationManagers\WorkProgramItemsRelationManager;
use App\Filament\Resources\MaintenanceServices\Schemas\MaintenanceServiceForm;
use App\Filament\Resources\MaintenanceServices\Tables\MaintenanceServicesTable;
use App\InventoryEntryRegistration;
use App\InventoryExitRegistration;
use App\InventoryLiftingReview;
use App\MaintenanceServiceStatus;
use App\Models\MaintenanceActivity;
use App\Models\MaintenanceService;
use App\Models\Material;
use App\Models\PlantMaterial;
use App\Models\ServiceMaterialBalance;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class MaintenanceServiceResource extends Resource
{
    protected static ?string $model = MaintenanceService::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|\UnitEnum|null $navigationGroup = 'Servicios';

    protected static ?string $navigationLabel = 'Servicios de mantenimiento';

    protected static ?string $modelLabel = 'Servicio de mantenimiento';

    protected static ?string $pluralModelLabel = 'Servicios de mantenimiento';

    public static function getNavigationLabel(): string
    {
        return auth()->user()?->hasRole('Supervisor', 'web')
            && ! auth()->user()?->hasRole(['Administrador', 'Jefe de supervisores'], 'web')
            ? 'Mis servicios'
            : parent::getNavigationLabel();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user())->with('plant.client');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('plant.client.name')->label('Cliente'),
            TextEntry::make('plant.name')->label('Planta'),
            TextEntry::make('name')->label('Nombre del Servicio'),
            TextEntry::make('order_number')->label('Pedido o contrato')->placeholder('Sin pedido'),
            TextEntry::make('start_date')->label('Fecha inicial')->date('d/m/Y'),
            TextEntry::make('end_date')->label('Fecha final')->date('d/m/Y')->placeholder('Sin fecha final'),
            TextEntry::make('report_frequency')->label('Periodicidad'),
            TextEntry::make('status')->label('Estado')->badge(),
            TextEntry::make('notes')->label('Notas')->columnSpanFull(),
        ]);
    }

    public static function form(Schema $schema): Schema
    {
        return MaintenanceServiceForm::configure($schema);
    }

    /** Results already use the scoped query; the destination reauthorizes access. */
    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return static::getUrl('view', ['record' => $record]);
    }

    public static function table(Table $table): Table
    {
        return MaintenanceServicesTable::configure($table);
    }

    /** @return array<int, Action> */
    public static function statusActions(): array
    {
        return [
            Action::make('startService')
                ->label('Iniciar Servicio')
                ->requiresConfirmation()
                ->visible(fn (MaintenanceService $record): bool => $record->status === MaintenanceServiceStatus::Planned)
                ->authorize(fn (MaintenanceService $record): bool => auth()->user()?->can('update', $record) ?? false)
                ->action(function (MaintenanceService $record): void {
                    static::transition($record, MaintenanceServiceStatus::Active);
                }),
            Action::make('completeService')
                ->label('Finalizar Servicio')
                ->requiresConfirmation()
                ->visible(fn (MaintenanceService $record): bool => $record->status === MaintenanceServiceStatus::Active)
                ->authorize(fn (MaintenanceService $record): bool => auth()->user()?->can('update', $record) ?? false)
                ->action(function (MaintenanceService $record): void {
                    static::transition($record, MaintenanceServiceStatus::Completed);
                }),
            Action::make('cancelService')
                ->label('Cancelar Servicio')
                ->requiresConfirmation()
                ->visible(fn (MaintenanceService $record): bool => $record->status === MaintenanceServiceStatus::Active)
                ->authorize(fn (MaintenanceService $record): bool => auth()->user()?->can('update', $record) ?? false)
                ->action(function (MaintenanceService $record): void {
                    static::transition($record, MaintenanceServiceStatus::Cancelled);
                }),
        ];
    }

    public static function getWorkProgramUrl(MaintenanceService $record): string
    {
        return static::getUrl('view', ['record' => $record, 'relation' => 'programa']);
    }

    public static function getActivitiesUrl(MaintenanceService $record): string
    {
        return static::getUrl('view', ['record' => $record, 'relation' => 'actividades']);
    }

    public static function activitiesCaptureAction(): Action
    {
        return Action::make('captureActivities')
            ->label('Capturar actividades')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->url(fn (MaintenanceService $record): string => static::getActivitiesUrl($record));
    }

    public static function workProgramAction(): Action
    {
        return Action::make('workProgram')
            ->label('Programa de trabajo')
            ->icon(Heroicon::OutlinedClipboardDocumentList)
            ->visible(fn (): bool => auth()->user()?->can('maintenance.program.view') ?? false)
            ->url(fn (MaintenanceService $record): string => static::getWorkProgramUrl($record));
    }

    public static function workProgramSamplePdfAction(): Action
    {
        return Action::make('workProgramSamplePdf')
            ->label('Descargar programa de trabajo')
            ->icon(Heroicon::OutlinedDocumentArrowDown)
            ->visible(fn (MaintenanceService $record): bool => (auth()->user()?->can('maintenance.program.view') ?? false)
                && (auth()->user()?->can('view', $record) ?? false))
            ->url(fn (MaintenanceService $record): string => route('maintenance-services.work-program.sample-pdf', $record));
    }

    public static function workProgramHistoryPdfAction(): Action
    {
        return Action::make('workProgramHistoryPdf')
            ->label('Descargar historial de modificaciones')
            ->icon(Heroicon::OutlinedDocumentArrowDown)
            ->visible(fn (MaintenanceService $record): bool => (auth()->user()?->can('maintenance.program.view') ?? false)
                && (auth()->user()?->can('view', $record) ?? false))
            ->url(fn (MaintenanceService $record): string => route('maintenance-services.work-program.history-pdf', $record));
    }

    public static function inventoryLiftingReviewAction(): Action
    {
        return Action::make('inventoryLiftingReview')
            ->label('Inventario inicial')
            ->icon(Heroicon::OutlinedClipboardDocumentCheck)
            ->visible(fn (): bool => (auth()->user()?->hasRole(['Administrador', 'Jefe de supervisores'], 'web') ?? false)
                && (auth()->user()?->can(InventoryLiftingReview::REVIEW_PERMISSION) ?? false))
            ->url(fn (MaintenanceService $record): string => static::getUrl('inventory-lifting', ['record' => $record]));
    }

    public static function inventoryEntryAction(MaintenanceService $service): Action
    {
        return Action::make('registerInventoryEntry')
            ->label('Registrar entrada de material')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('success')
            ->modalHeading('Registrar entrada de material')
            ->modalSubmitActionLabel('Registrar entrada')
            ->authorize(fn (): bool => auth()->user()?->can('operate', [$service, InventoryEntryRegistration::PERMISSION]) ?? false)
            ->visible(fn (): bool => auth()->user()?->can('operate', [$service, InventoryEntryRegistration::PERMISSION]) ?? false)
            ->schema([
                Select::make('material_id')
                    ->label('Material')
                    ->required()
                    ->searchable()
                    ->live()
                    ->getSearchResultsUsing(fn (string $search): array => PlantMaterial::query()
                        ->availableFor($service->plant)
                        ->whereHas('material', fn (Builder $query): Builder => $query
                            ->where(fn (Builder $material): Builder => $material
                                ->where('code', 'like', "%{$search}%")
                                ->orWhere('name', 'like', "%{$search}%")))
                        ->with('material.unit')
                        ->limit(50)
                        ->get()
                        ->mapWithKeys(fn (PlantMaterial $plantMaterial): array => [
                            $plantMaterial->material_id => static::materialOptionLabel($plantMaterial->material),
                        ])->all())
                    ->getOptionLabelUsing(function (mixed $value) use ($service): ?string {
                        $material = PlantMaterial::query()
                            ->availableFor($service->plant)
                            ->with('material.unit')
                            ->where('material_id', $value)
                            ->first()
                            ?->material;

                        return $material === null ? null : static::materialOptionLabel($material);
                    }),
                Placeholder::make('current_balance')
                    ->label('Saldo actual')
                    ->content(function (Get $get) use ($service): string {
                        if (! filled($get('material_id'))) {
                            return 'Seleccione un material para consultar su saldo.';
                        }

                        $balance = ServiceMaterialBalance::query()
                            ->where('maintenance_service_id', $service->getKey())
                            ->where('material_id', $get('material_id'))
                            ->first();

                        return $balance === null
                            ? 'Sin saldo inicial aplicado para este material.'
                            : (string) $balance->quantity;
                    }),
                TextInput::make('quantity')
                    ->label('Cantidad recibida')
                    ->numeric()
                    ->required()
                    ->step('0.001')
                    ->rules(['decimal:0,3']),
                DatePicker::make('effective_date')
                    ->label('Fecha del movimiento')
                    ->required()
                    ->default(now(config('app.timezone'))->toDateString()),
                Textarea::make('observations')
                    ->label('Observaciones')
                    ->maxLength(65535)
                    ->columnSpanFull(),
            ])
            ->action(function (array $data) use ($service): void {
                app(InventoryEntryRegistration::class)->register(
                    auth()->user(),
                    (int) $service->getKey(),
                    (int) $data['material_id'],
                    (string) $data['quantity'],
                    (string) $data['effective_date'],
                    filled($data['observations'] ?? null) ? (string) $data['observations'] : null,
                );

                Notification::make()->title('La entrada de material se registró correctamente.')->success()->send();
            });
    }

    public static function inventoryExitAction(MaintenanceService $service): Action
    {
        return Action::make('registerInventoryExit')
            ->label('Registrar salida de material')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->color('warning')
            ->modalHeading('Registrar salida de material')
            ->modalSubmitActionLabel('Registrar salida')
            ->authorize(fn (): bool => auth()->user()?->can('operate', [$service, InventoryExitRegistration::PERMISSION]) ?? false)
            ->visible(fn (): bool => auth()->user()?->can('operate', [$service, InventoryExitRegistration::PERMISSION]) ?? false)
            ->schema([
                Select::make('activity_id')
                    ->label('Actividad de mantenimiento')
                    ->required()
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => static::eligibleActivityQuery($service)
                        ->where(fn (Builder $query): Builder => $query
                            ->where('concept_code', 'like', "%{$search}%")
                            ->orWhere('concept_name', 'like', "%{$search}%"))
                        ->orderByDesc('id')
                        ->limit(50)
                        ->get()
                        ->mapWithKeys(fn (MaintenanceActivity $activity): array => [
                            $activity->getKey() => static::activityOptionLabel($activity),
                        ])->all())
                    ->getOptionLabelUsing(function (mixed $value) use ($service): ?string {
                        $activity = static::eligibleActivityQuery($service)->whereKey($value)->first();

                        return $activity === null ? null : static::activityOptionLabel($activity);
                    }),
                Select::make('material_id')
                    ->label('Material')
                    ->required()
                    ->searchable()
                    ->live()
                    ->getSearchResultsUsing(fn (string $search): array => static::exitMaterialOptions($service, $search))
                    ->getOptionLabelUsing(function (mixed $value) use ($service): ?string {
                        $plantMaterial = static::availablePlantMaterials($service)
                            ->where('material_id', $value)
                            ->with('material.unit')
                            ->first();

                        if ($plantMaterial === null) {
                            return null;
                        }

                        $quantity = ServiceMaterialBalance::query()
                            ->where('maintenance_service_id', $service->getKey())
                            ->where('material_id', $plantMaterial->material_id)
                            ->value('quantity');

                        return static::exitMaterialOptionLabel($plantMaterial, $quantity);
                    }),
                Placeholder::make('available_balance')
                    ->label('Saldo disponible')
                    ->content(function (Get $get) use ($service): string {
                        if (! filled($get('material_id'))) {
                            return 'Seleccione un material para consultar su saldo.';
                        }

                        $balance = ServiceMaterialBalance::query()
                            ->where('maintenance_service_id', $service->getKey())
                            ->where('material_id', $get('material_id'))
                            ->first();

                        return $balance === null ? 'Sin saldo inicial aplicado.' : (string) $balance->quantity;
                    }),
                TextInput::make('quantity')
                    ->label('Cantidad utilizada')
                    ->numeric()
                    ->required()
                    ->step('0.001')
                    ->rules(['decimal:0,3']),
                DatePicker::make('effective_date')
                    ->label('Fecha del movimiento')
                    ->required()
                    ->default(now(config('app.timezone'))->toDateString()),
                Textarea::make('observations')
                    ->label('Observaciones')
                    ->maxLength(65535)
                    ->columnSpanFull(),
            ])
            ->action(function (array $data) use ($service): void {
                app(InventoryExitRegistration::class)->register(
                    auth()->user(),
                    (int) $service->getKey(),
                    (int) $data['activity_id'],
                    (int) $data['material_id'],
                    (string) $data['quantity'],
                    (string) $data['effective_date'],
                    filled($data['observations'] ?? null) ? (string) $data['observations'] : null,
                );

                Notification::make()->title('La salida de material se registró correctamente.')->success()->send();
            });
    }

    /** @return Builder<MaintenanceActivity> */
    private static function eligibleActivityQuery(MaintenanceService $service): Builder
    {
        return $service->activities()
            ->whereIn('status', ['pending', 'in_progress'])
            ->whereNull('cancelled_at')
            ->getQuery();
    }

    /** @return Builder<PlantMaterial> */
    private static function availablePlantMaterials(MaintenanceService $service): Builder
    {
        return PlantMaterial::query()
            ->availableFor($service->plant)
            ->whereHas('material.serviceMaterialBalances', fn (Builder $query): Builder => $query
                ->where('maintenance_service_id', $service->getKey())
                ->where('quantity', '>', 0));
    }

    /** @return array<int, string> */
    private static function exitMaterialOptions(MaintenanceService $service, string $search): array
    {
        $plantMaterials = static::availablePlantMaterials($service)
            ->whereHas('material', fn (Builder $query): Builder => $query
                ->where(fn (Builder $material): Builder => $material
                    ->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")))
            ->with('material.unit')
            ->limit(50)
            ->get();
        $balances = ServiceMaterialBalance::query()
            ->where('maintenance_service_id', $service->getKey())
            ->whereIn('material_id', $plantMaterials->pluck('material_id'))
            ->pluck('quantity', 'material_id');

        return $plantMaterials->mapWithKeys(fn (PlantMaterial $plantMaterial): array => [
            $plantMaterial->material_id => static::exitMaterialOptionLabel($plantMaterial, $balances->get($plantMaterial->material_id)),
        ])->all();
    }

    private static function activityOptionLabel(MaintenanceActivity $activity): string
    {
        $concept = trim(implode(' — ', array_filter([$activity->concept_code, $activity->concept_name])));

        return sprintf('%s (Actividad #%s, %s)', $concept !== '' ? $concept : 'Actividad', $activity->getKey(), $activity->status === 'pending' ? 'Pendiente' : 'En progreso');
    }

    private static function exitMaterialOptionLabel(PlantMaterial $plantMaterial, mixed $balanceQuantity): string
    {
        $material = $plantMaterial->material;

        return sprintf('%s — %s (%s) · Disponible: %s', $material->code, $material->name, $material->unit->symbol, $balanceQuantity ?? '0.000');
    }

    private static function materialOptionLabel(Material $material): string
    {
        return sprintf('%s — %s (%s)', $material->code, $material->name, $material->unit->symbol);
    }

    private static function transition(MaintenanceService $record, MaintenanceServiceStatus $target): void
    {
        try {
            $changed = $record->transitionTo($target);
        } catch (ValidationException $exception) {
            Notification::make()->title($exception->validator->errors()->first())->danger()->send();

            return;
        }

        if ($changed) {
            Notification::make()->title("Servicio {$target->getLabel()}.")->success()->send();
        }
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
            'supervisores' => SupervisorAssignmentsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMaintenanceServices::route('/'),
            'create' => CreateMaintenanceService::route('/create'),
            'view' => ViewMaintenanceService::route('/{record}'),
            'inventory-lifting' => ReviewInventoryLifting::route('/{record}/inventario-inicial'),
            'edit' => EditMaintenanceService::route('/{record}/edit'),
        ];
    }
}
