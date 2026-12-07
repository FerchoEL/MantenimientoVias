<?php

namespace App\Filament\Resources\MaintenanceServices\RelationManagers;

use App\Filament\Resources\MaintenanceServices\Pages\EditMaintenanceService;
use App\Filament\Resources\MaintenanceServices\Pages\ViewMaintenanceService;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ViewMaintenanceService as SupervisorViewMaintenanceService;
use App\MaintenanceFindingCapture;
use App\MaintenancePeriodStatus;
use App\Models\MaintenanceFinding;
use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\Track;
use App\Models\TrackSection;
use App\Models\TrackSwitch;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class FindingsRelationManager extends RelationManager
{
    protected static string $relationship = 'findings';

    protected static ?string $title = 'Hallazgos';

    protected static bool $isLazy = false;

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof MaintenanceService
            && in_array($pageClass, [EditMaintenanceService::class, ViewMaintenanceService::class, SupervisorViewMaintenanceService::class], true)
            && (auth()->user()?->can('maintenance.finding.view') ?? false)
            && (auth()->user()?->can('view', $ownerRecord) ?? false);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Información del Servicio')->schema([
                Placeholder::make('service_context')->label('Servicio')->content($this->getOwnerRecord()->name),
                Placeholder::make('plant_context')->label('Planta')->content($this->getOwnerRecord()->plant->name),
                Select::make('maintenance_period_id')->label('Periodo')->required()->searchable()
                    ->options(fn (): array => $this->openPeriods()->mapWithKeys(fn (MaintenancePeriod $period): array => [$period->id => $this->periodLabel($period)])->all())
                    ->default(fn (): ?int => $this->openPeriods()->first(fn (MaintenancePeriod $period): bool => now()->betweenIncluded($period->start_date, $period->end_date))?->id),
            ])->columns(3),
            Section::make('Información del hallazgo')->schema([
                DatePicker::make('detected_at')->label('Fecha de detección')->required()->default(now())->maxDate(now()),
                Textarea::make('description')->label('Descripción del hallazgo')->placeholder('Describa la condición detectada y su ubicación o características relevantes.')
                    ->required()->maxLength(65535)->columnSpanFull(),
            ]),
            Section::make('Ubicación (opcional)')->schema([
                Radio::make('location_type')->label('Tipo de ubicación')->options([
                    'track' => 'Vía y Tramo',
                    'switch' => 'Cambio de vía',
                ])->live()->afterStateUpdated(function (Set $set, mixed $state): void {
                    if ($state !== 'track') {
                        $set('track_id', null);
                        $set('track_section_id', null);
                    }
                    if ($state !== 'switch') {
                        $set('track_switch_id', null);
                    }
                }),
                Select::make('track_id')->label('Vía')->searchable()->live()
                    ->visible(fn (Get $get): bool => $get('location_type') === 'track')
                    ->required(fn (Get $get): bool => $get('location_type') === 'track')
                    ->options(fn (): array => Track::query()->where('plant_id', $this->getOwnerRecord()->plant_id)->where('active', true)->orderBy('name')->pluck('name', 'id')->all())
                    ->afterStateUpdated(function (Set $set): void {
                        $set('track_section_id', null);
                        $set('track_switch_id', null);
                    }),
                Select::make('track_section_id')->label('Tramo')->searchable()
                    ->visible(fn (Get $get): bool => $get('location_type') === 'track')
                    ->required(fn (Get $get): bool => $get('location_type') === 'track')
                    ->options(fn (Get $get): array => TrackSection::query()->where('track_id', $get('track_id'))->where('active', true)->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('track_switch_id')->label('Cambio de vía')->searchable()
                    ->visible(fn (Get $get): bool => $get('location_type') === 'switch')
                    ->required(fn (Get $get): bool => $get('location_type') === 'switch')
                    ->options(fn (): array => TrackSwitch::query()->where('plant_id', $this->getOwnerRecord()->plant_id)->where('active', true)->orderBy('name')->pluck('name', 'id')->all())
                    ->afterStateUpdated(function (Set $set): void {
                        $set('track_id', null);
                        $set('track_section_id', null);
                    }),
            ])->columns(2),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['period', 'creator', 'track', 'section.track', 'trackSwitch'])
                ->orderByDesc('detected_at')
                ->orderByDesc('id'))
            ->columns([
                TextColumn::make('detected_at')->label('Fecha de detección')->date('d/m/Y')->sortable(),
                TextColumn::make('description')->label('Descripción')->limit(80)->tooltip(fn (MaintenanceFinding $record): string => $record->description)->wrap(),
                TextColumn::make('period')->label('Periodo')->state(fn (MaintenanceFinding $record): string => $this->periodLabel($record->period)),
                TextColumn::make('location')->label('Ubicación')->state(fn (MaintenanceFinding $record): string => $record->track?->name
                    ? $record->track->name.' / '.$record->section?->name
                    : ($record->trackSwitch?->name ?? 'Sin ubicación')),
                TextColumn::make('creator.name')->label('Registró'),
                TextColumn::make('created_at')->label('Fecha de captura')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->headerActions([
                CreateAction::make()->label('Registrar hallazgo')->modalSubmitActionLabel('Guardar hallazgo')
                    ->authorize(fn (): bool => auth()->user()?->can('create', [MaintenanceFinding::class, $this->getOwnerRecord()]) ?? false)
                    ->using(function (array $data): MaintenanceFinding {
                        try {
                            return app(MaintenanceFindingCapture::class)->create(auth()->user(), $this->getOwnerRecord()->id, $data);
                        } catch (ValidationException $exception) {
                            Notification::make()->title($exception->validator->errors()->first())->danger()->send();

                            throw $exception;
                        }
                    }),
            ])
            ->recordActions([
                Action::make('viewFinding')->label('Ver detalle')->modalHeading('Detalle del hallazgo')->modalSubmitAction(false)->modalCancelActionLabel('Cerrar')
                    ->authorize(fn (MaintenanceFinding $record): bool => auth()->user()?->can('view', $record) ?? false)
                    ->schema([
                        Placeholder::make('detected_at')->label('Fecha de detección')->content(fn (MaintenanceFinding $record): string => $record->detected_at->format('d/m/Y')),
                        Placeholder::make('period')->label('Periodo')->content(fn (MaintenanceFinding $record): string => $this->periodLabel($record->period)),
                        Placeholder::make('location')->label('Ubicación')->content(fn (MaintenanceFinding $record): string => $record->track?->name
                            ? $record->track->name.' / '.$record->section?->name
                            : ($record->trackSwitch?->name ?? 'Sin ubicación')),
                        Placeholder::make('creator')->label('Registró')->content(fn (MaintenanceFinding $record): string => $record->creator->name),
                        Placeholder::make('created_at')->label('Fecha de captura')->content(fn (MaintenanceFinding $record): string => $record->created_at->format('d/m/Y H:i')),
                        Placeholder::make('description')->label('Descripción')->content(fn (MaintenanceFinding $record): string => $record->description)->columnSpanFull(),
                    ]),
            ]);
    }

    /** @return Collection<int, MaintenancePeriod> */
    private function openPeriods(): Collection
    {
        return $this->getOwnerRecord()->periods()->where('status', MaintenancePeriodStatus::Open)->orderByDesc('start_date')->orderByDesc('id')->get();
    }

    private function periodLabel(MaintenancePeriod $period): string
    {
        return $period->start_date->format('d/m/Y').' al '.$period->end_date->format('d/m/Y');
    }
}
