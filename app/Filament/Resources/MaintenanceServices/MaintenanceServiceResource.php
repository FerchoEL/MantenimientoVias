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
use App\Filament\Resources\MaintenanceServices\RelationManagers\InventoryMovementsRelationManager;
use App\Filament\Resources\MaintenanceServices\RelationManagers\ServiceMaterialBalancesRelationManager;
use App\Filament\Resources\MaintenanceServices\RelationManagers\SupervisorAssignmentsRelationManager;
use App\Filament\Resources\MaintenanceServices\RelationManagers\WorkProgramItemsRelationManager;
use App\Filament\Resources\MaintenanceServices\Schemas\MaintenanceServiceForm;
use App\Filament\Resources\MaintenanceServices\Tables\MaintenanceServicesTable;
use App\InventoryEntryRegistration;
use App\InventoryExitRegistration;
use App\InventoryLiftingReview;
use App\MaintenancePeriodInventoryConsolidation;
use App\MaintenancePeriodLifecycle;
use App\MaintenancePeriodStatus;
use App\MaintenanceServiceStatus;
use App\Models\MaintenanceActivity;
use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\Material;
use App\Models\ServiceMaterialBalance;
use App\Models\User;
use App\ReportFrequency;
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
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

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
            TextEntry::make('period_review_status')->label('Periodos')->bulleted()->placeholder('Sin periodos')->columnSpanFull()->state(fn (MaintenanceService $record): array => $record->periods()
                ->orderBy('start_date')->get()->map(fn ($period): string => $period->start_date->format('d/m/Y').' – '.$period->end_date->format('d/m/Y').' · '.match ($period->status) {
                    MaintenancePeriodStatus::Open => 'Abierto',
                    MaintenancePeriodStatus::Submitted => 'En revisión',
                    MaintenancePeriodStatus::ChangesRequested => 'Cambios solicitados',
                    MaintenancePeriodStatus::Approved => 'Aprobado',
                    MaintenancePeriodStatus::Closed => 'Cerrado',
                })->all()),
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

    public static function submitPeriodAction(): Action
    {
        return Action::make('submitPeriod')
            ->label('Enviar a revisión')
            ->requiresConfirmation()
            ->visible(fn (MaintenanceService $record): bool => (auth()->user()?->can('operate', [$record, 'maintenance.report.submit']) ?? false)
                && $record->report_frequency !== ReportFrequency::None
                && $record->periods()->where('status', MaintenancePeriodStatus::Open)->whereDate('end_date', '<=', now(config('app.timezone'))->toDateString())->exists())
            ->authorize(fn (MaintenanceService $record): bool => auth()->user()?->can('operate', [$record, 'maintenance.report.submit']) ?? false)
            ->schema([
                Select::make('period_id')->label('Periodo')->required()
                    ->options(fn (MaintenanceService $record): array => $record->periods()->where('status', MaintenancePeriodStatus::Open)
                        ->whereDate('end_date', '<=', now(config('app.timezone'))->toDateString())
                        ->orderBy('start_date')->get()->mapWithKeys(fn ($period): array => [$period->id => $period->start_date->format('d/m/Y').' – '.$period->end_date->format('d/m/Y')])->all()),
            ])
            ->action(function (MaintenanceService $record, array $data): void {
                app(MaintenancePeriodLifecycle::class)->submit(auth()->user(), $record->id, (int) $data['period_id']);
                Notification::make()->title('Periodo enviado a revisión')->success()->send();
            });
    }

    public static function reviewPeriodInventoryAction(): Action
    {
        return Action::make('reviewPeriodInventory')
            ->label('Revisar inventario del Periodo')
            ->icon(Heroicon::OutlinedClipboardDocumentList)
            ->visible(fn (MaintenanceService $record): bool => (auth()->user()?->can('maintenance.inventory.view') ?? false)
                && (auth()->user()?->can('view', $record) ?? false))
            ->authorize(fn (MaintenanceService $record): bool => (auth()->user()?->can('maintenance.inventory.view') ?? false)
                && (auth()->user()?->can('view', $record) ?? false))
            ->modalHeading('Inventario del Periodo')
            ->modalWidth('7xl')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Cerrar')
            ->action(fn (): null => null)
            ->schema([
                Select::make('period_id')->label('Periodo')->live()
                    ->options(function (MaintenanceService $record): array {
                        static::authorizePeriodInventory($record);

                        return $record->periods()->orderBy('start_date')->get()->mapWithKeys(fn (MaintenancePeriod $period): array => [
                            $period->getKey() => $period->start_date->format('d/m/Y').' – '.$period->end_date->format('d/m/Y'),
                        ])->all();
                    }),
                View::make('filament.resources.maintenance-services.period-inventory-summary')
                    ->viewData(fn (MaintenanceService $record, Get $get): array => ['summary' => static::periodInventorySummary($record, $get('period_id'))]),
            ]);
    }

    private static function authorizePeriodInventory(MaintenanceService $record): User
    {
        $actor = User::query()->findOrFail(auth()->id());
        Gate::forUser($actor)->authorize('maintenance.inventory.view');
        Gate::forUser($actor)->authorize('view', $record);

        return $actor;
    }

    private static function periodInventorySummary(MaintenanceService $record, mixed $periodId): array
    {
        $actor = static::authorizePeriodInventory($record);
        if (blank($periodId)) {
            return ['service' => $record->name];
        }

        if ((! is_int($periodId) && ! is_string($periodId)) || ! ctype_digit((string) $periodId)) {
            return ['service' => $record->name, 'error' => 'Seleccione un Periodo válido de este Servicio.'];
        }

        $period = $record->periods()->whereKey($periodId)->first();
        if ($period === null) {
            return ['service' => $record->name, 'error' => 'Seleccione un Periodo válido de este Servicio.'];
        }

        $summary = ['service' => $record->name, 'period' => $period];
        try {
            if ($period->status === MaintenancePeriodStatus::Open) {
                $summary['kind'] = 'Provisional';
                $summary['lines'] = app(MaintenancePeriodInventoryConsolidation::class)->calculate($actor, $period->getKey());
            } elseif (in_array($period->status, [MaintenancePeriodStatus::Approved, MaintenancePeriodStatus::Closed], true)
                && ($inventory = $period->inventory()->with('lines')->first()) !== null) {
                $summary['kind'] = 'Histórico definitivo';
                $summary['lines'] = $inventory->lines->toArray();
            } else {
                $summary['error'] = 'No hay un corte histórico definitivo disponible para este Periodo.';
            }
        } catch (ValidationException $exception) {
            $summary['error'] = collect($exception->errors())->flatten()->first();
        } catch (Throwable $exception) {
            report($exception);
            $summary['error'] = 'No fue posible consultar el inventario del Periodo. Inténtelo nuevamente.';
        }

        return $summary;
    }

    public static function openPeriodAction(): Action
    {
        return Action::make('openPeriod')
            ->label('Abrir siguiente Periodo')
            ->modalSubmitActionLabel('Abrir Periodo')
            ->visible(fn (MaintenanceService $record): bool => (auth()->user()?->hasRole(['Administrador', 'Jefe de supervisores'], 'web') ?? false)
                && (auth()->user()?->can('create', [MaintenancePeriod::class, $record]) ?? false)
                && $record->acceptsNewOperations())
            ->authorize(fn (MaintenanceService $record): bool => (auth()->user()?->hasRole(['Administrador', 'Jefe de supervisores'], 'web') ?? false)
                && (auth()->user()?->can('create', [MaintenancePeriod::class, $record]) ?? false))
            ->schema([
                Placeholder::make('service_name')->label('Servicio')->content(fn (MaintenanceService $record): string => $record->name),
                Placeholder::make('frequency')->label('Frecuencia')->content(fn (MaintenanceService $record): string => $record->report_frequency->getLabel()),
                Placeholder::make('no_range')->label('')->content('No hay un siguiente Periodo válido. Revise la vigencia y la continuidad del Servicio.')
                    ->visible(fn (MaintenanceService $record): bool => $record->report_frequency !== ReportFrequency::None
                        && app(MaintenancePeriodLifecycle::class)->suggestNextDates($record) === null),
                DatePicker::make('start_date')->label('Fecha inicial')->required()
                    ->readOnly(fn (MaintenanceService $record): bool => $record->report_frequency !== ReportFrequency::None)
                    ->default(fn (MaintenanceService $record): ?string => app(MaintenancePeriodLifecycle::class)->suggestNextDates($record)['start_date'] ?? null),
                DatePicker::make('end_date')->label('Fecha final')->required()
                    ->readOnly(fn (MaintenanceService $record): bool => $record->report_frequency !== ReportFrequency::None)
                    ->default(fn (MaintenanceService $record): ?string => app(MaintenancePeriodLifecycle::class)->suggestNextDates($record)['end_date'] ?? null),
            ])
            ->action(function (MaintenanceService $record, array $data, Action $action): void {
                try {
                    app(MaintenancePeriodLifecycle::class)->open(auth()->user(), $record->id, $data);
                } catch (ValidationException $exception) {
                    Notification::make()->title('No se pudo abrir el Periodo')->body(collect($exception->errors())->flatten()->first())->danger()->send();
                    $action->halt();
                }
                Notification::make()->title('Periodo abierto')->success()->send();
            });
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
                    ->getSearchResultsUsing(fn (string $search): array => Material::query()
                        ->where('is_active', true)
                        ->where(fn (Builder $query): Builder => $query
                            ->where('code', 'like', "%{$search}%")
                            ->orWhere('name', 'like', "%{$search}%"))
                        ->with('unit')
                        ->limit(50)
                        ->get()
                        ->mapWithKeys(fn (Material $material): array => [
                            $material->getKey() => static::materialOptionLabel($material),
                        ])->all())
                    ->getOptionLabelUsing(function (mixed $value): ?string {
                        $material = Material::query()
                            ->where('is_active', true)
                            ->with('unit')
                            ->whereKey($value)
                            ->first();

                        return $material === null ? null : static::materialOptionLabel($material);
                    }),
                Placeholder::make('current_balance')
                    ->label('Saldo actual')
                    ->content(function (Get $get) use ($service): string {
                        if (! filled($get('material_id'))) {
                            return 'Seleccione un material para consultar su saldo.';
                        }

                        $balance = ServiceMaterialBalance::query()
                            ->with('material.unit')
                            ->where('maintenance_service_id', $service->getKey())
                            ->where('material_id', $get('material_id'))
                            ->first();

                        if ($balance === null) {
                            return 'Sin saldo previo; la entrada inicializará el saldo en 0.000.';
                        }

                        return static::balanceStatusLabel($balance);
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
            ->action(function (array $data, Action $action) use ($service): void {
                try {
                    app(InventoryEntryRegistration::class)->register(
                        auth()->user(),
                        (int) $service->getKey(),
                        (int) $data['material_id'],
                        (string) $data['quantity'],
                        (string) $data['effective_date'],
                        filled($data['observations'] ?? null) ? (string) $data['observations'] : null,
                    );
                } catch (ValidationException $exception) {
                    static::notifyInventoryValidation($exception);
                    $action->halt();
                }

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
                        $material = static::availableExitMaterials($service)
                            ->whereKey($value)
                            ->with('unit')
                            ->first();

                        if ($material === null) {
                            return null;
                        }

                        $quantity = ServiceMaterialBalance::query()
                            ->where('maintenance_service_id', $service->getKey())
                            ->where('material_id', $material->getKey())
                            ->value('quantity');

                        return static::exitMaterialOptionLabel($material, $quantity);
                    }),
                Placeholder::make('available_balance')
                    ->label('Saldo disponible')
                    ->content(function (Get $get) use ($service): string {
                        if (! filled($get('material_id'))) {
                            return 'Seleccione un material para consultar su saldo.';
                        }

                        $balance = ServiceMaterialBalance::query()
                            ->with('material.unit')
                            ->where('maintenance_service_id', $service->getKey())
                            ->where('material_id', $get('material_id'))
                            ->first();

                        return $balance === null ? 'Sin saldo previo; no se puede registrar una salida.' : static::balanceStatusLabel($balance);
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
            ->action(function (array $data, Action $action) use ($service): void {
                try {
                    app(InventoryExitRegistration::class)->register(
                        auth()->user(),
                        (int) $service->getKey(),
                        (int) $data['activity_id'],
                        (int) $data['material_id'],
                        (string) $data['quantity'],
                        (string) $data['effective_date'],
                        filled($data['observations'] ?? null) ? (string) $data['observations'] : null,
                    );
                } catch (ValidationException $exception) {
                    static::notifyInventoryValidation($exception);
                    $action->halt();
                }

                Notification::make()->title('La salida de material se registró correctamente.')->success()->send();
            });
    }

    public static function notifyInventoryValidation(ValidationException $exception): void
    {
        $message = collect($exception->errors())->flatten()->first();
        if (is_string($message) && str_starts_with($message, 'La fecha debe pertenecer a un Periodo abierto existente del Servicio.')) {
            $message = 'La fecha debe pertenecer a un Periodo abierto. Un Periodo enviado a revisión no admite movimientos.';
        }

        Notification::make()->title($message)->danger()->send();
    }

    /** @return Builder<MaintenanceActivity> */
    private static function eligibleActivityQuery(MaintenanceService $service): Builder
    {
        return $service->activities()
            ->whereIn('status', ['pending', 'in_progress'])
            ->whereNull('cancelled_at')
            ->getQuery();
    }

    /** @return Builder<Material> */
    private static function availableExitMaterials(MaintenanceService $service): Builder
    {
        return Material::query()
            ->where('is_active', true)
            ->whereHas('serviceMaterialBalances', fn (Builder $query): Builder => $query
                ->where('maintenance_service_id', $service->getKey())
                ->where('quantity', '>', 0));
    }

    /** @return array<int, string> */
    private static function exitMaterialOptions(MaintenanceService $service, string $search): array
    {
        $materials = static::availableExitMaterials($service)
            ->where(fn (Builder $query): Builder => $query
                ->where('code', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%"))
            ->with('unit')
            ->limit(50)
            ->get();
        $balances = ServiceMaterialBalance::query()
            ->where('maintenance_service_id', $service->getKey())
            ->whereIn('material_id', $materials->modelKeys())
            ->pluck('quantity', 'material_id');

        return $materials->mapWithKeys(fn (Material $material): array => [
            $material->getKey() => static::exitMaterialOptionLabel($material, $balances->get($material->getKey())),
        ])->all();
    }

    private static function activityOptionLabel(MaintenanceActivity $activity): string
    {
        $concept = trim(implode(' — ', array_filter([$activity->concept_code, $activity->concept_name])));

        return sprintf('%s (Actividad #%s, %s)', $concept !== '' ? $concept : 'Actividad', $activity->getKey(), $activity->status === 'pending' ? 'Pendiente' : 'En progreso');
    }

    private static function exitMaterialOptionLabel(Material $material, mixed $balanceQuantity): string
    {
        return sprintf('%s — %s (%s) · Disponible: %s', $material->code, $material->name, $material->unit->symbol, $balanceQuantity ?? '0.000');
    }

    private static function balanceStatusLabel(ServiceMaterialBalance $balance): string
    {
        $label = (string) $balance->quantity.' '.($balance->material?->unit?->symbol ?? '');

        return $balance->inventoryWarning() === null
            ? $label
            : $label.' · ⚠ '.$balance->inventoryWarning();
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
            'existencias' => ServiceMaterialBalancesRelationManager::class,
            'movimientos' => InventoryMovementsRelationManager::class,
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
