<?php

namespace App\Filament\Resources\MaintenanceServices\RelationManagers;

use App\Filament\Resources\MaintenanceServices\Pages\EditMaintenanceService;
use App\Filament\Resources\MaintenanceServices\Pages\ViewMaintenanceService;
use App\Filament\Supervisor\Resources\MaintenanceServices\Pages\ViewMaintenanceService as SupervisorViewMaintenanceService;
use App\MaintenanceWorkProgram;
use App\MaintenanceWorkProgramStatus;
use App\Models\MaintenanceActivityConcept;
use App\Models\MaintenanceActivitySuboption;
use App\Models\MaintenanceService;
use App\Models\MaintenanceUnit;
use App\Models\MaintenanceWorkProgram as WorkProgram;
use App\Models\MaintenanceWorkProgramItem;
use App\Models\Track;
use App\Models\TrackSection;
use App\Models\TrackSwitch;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class WorkProgramItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'workProgramItems';

    protected static ?string $title = 'Programa de trabajo';

    protected static bool $isLazy = false;

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof MaintenanceService
            && in_array($pageClass, [EditMaintenanceService::class, ViewMaintenanceService::class, SupervisorViewMaintenanceService::class], true)
            && (auth()->user()?->can('viewProgram', [MaintenanceWorkProgramItem::class, $ownerRecord]) ?? false);
    }

    public function isReadOnly(): bool
    {
        return ! (auth()->user()?->can('create', [MaintenanceWorkProgramItem::class, $this->getOwnerRecord()]) ?? false);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('maintenance_activity_concept_id')->label('Concepto')->required()->searchable()->live()
                ->options(fn (?MaintenanceWorkProgramItem $record): array => MaintenanceActivityConcept::query()
                    ->where(fn (Builder $query): Builder => $query->where(fn (Builder $active): Builder => $active->where('active', true)->whereHas('category', fn (Builder $category): Builder => $category->where('active', true)))
                        ->orWhereKey($record?->maintenance_activity_concept_id))
                    ->orderBy('name')->get()->mapWithKeys(fn (MaintenanceActivityConcept $concept): array => [$concept->id => trim(($concept->code ? $concept->code.' — ' : '').$concept->name)])->all())
                ->afterStateUpdated(function (Set $set, mixed $state): void {
                    $set('maintenance_activity_suboption_id', null);
                    $concept = MaintenanceActivityConcept::query()->find($state);
                    $unit = $concept?->unit;
                    $set('maintenance_unit_id', $unit?->active ? $unit->id : null);
                }),
            Select::make('maintenance_activity_suboption_id')->label('Subopción')->searchable()->live()
                ->options(fn (Get $get, ?MaintenanceWorkProgramItem $record): array => MaintenanceActivitySuboption::query()
                    ->where('maintenance_activity_concept_id', $get('maintenance_activity_concept_id'))
                    ->where(fn (Builder $query): Builder => $query->where('active', true)->orWhereKey($record?->maintenance_activity_suboption_id))
                    ->orderBy('name')->pluck('name', 'id')->all()),
            Select::make('maintenance_unit_id')->label('Unidad de medida')->required()->searchable()->live()
                ->helperText('Se sugiere la unidad del concepto; no se realizan conversiones.')
                ->options(fn (?MaintenanceWorkProgramItem $record): array => MaintenanceUnit::query()
                    ->where(fn (Builder $query): Builder => $query->where('active', true)->orWhereKey($record?->maintenance_unit_id))
                    ->orderBy('name')->get()->mapWithKeys(fn (MaintenanceUnit $unit): array => [$unit->id => $unit->name.' ('.$unit->symbol.')'])->all()),
            TextInput::make('quantity')->label('Cantidad programada')->numeric()->required()->live(onBlur: true)->minValue(0.01)->maxValue(9999999999.99)->step(0.01)->rules(['decimal:0,2']),
            Select::make('track_id')->label('Vía prevista')->searchable()->live()
                ->options(fn (?MaintenanceWorkProgramItem $record): array => $this->locations(Track::class, $record?->track_id))
                ->afterStateUpdated(function (Get $get, Set $set, mixed $state): void {
                    $sectionTrackId = TrackSection::query()->whereKey($get('track_section_id'))->value('track_id');
                    if ($sectionTrackId !== null && (string) $sectionTrackId !== (string) $state) {
                        $set('track_section_id', null);
                    }
                    if (filled($state)) {
                        $set('track_switch_id', null);
                    }
                }),
            Select::make('track_section_id')->label('Tramo previsto')->searchable()->live()
                ->options(fn (Get $get, ?MaintenanceWorkProgramItem $record): array => $this->locations(TrackSection::class, $record?->track_section_id, $get('track_id'))),
            Select::make('track_switch_id')->label('Cambio previsto')->searchable()->live()
                ->helperText('Seleccione Cambio de vía o Vía con Tramo. Puede dejarla pendiente de definición.')
                ->options(fn (?MaintenanceWorkProgramItem $record): array => $this->locations(TrackSwitch::class, $record?->track_switch_id))
                ->afterStateUpdated(function (Set $set, mixed $state): void {
                    if (filled($state)) {
                        $set('track_id', null);
                        $set('track_section_id', null);
                    }
                }),
            TextInput::make('sort_order')->label('Orden')->integer()->required()->minValue(0)->maxValue(2147483647)->default(0),
            Textarea::make('notes')->label('Observaciones')->maxLength(5000)->columnSpanFull(),
            Textarea::make('reprogramming_reason')->label('Motivo de reprogramación')->maxLength(1000)
                ->visible(fn (): bool => $this->program()->status === MaintenanceWorkProgramStatus::Active)
                ->required(fn (Get $get, ?MaintenanceWorkProgramItem $record): bool => $this->requiresReprogrammingReason($record, $get))
                ->columnSpanFull(),
        ]);
    }

    /** @param class-string<Model> $model @return array<int, string> */
    private function locations(string $model, ?int $historicalId, mixed $trackId = null): array
    {
        $plantId = $this->getOwnerRecord()->plant_id;
        $query = $model::query();
        if ($model === TrackSection::class) {
            $query->with('track')->whereHas('track', fn (Builder $track): Builder => $track->where('plant_id', $plantId));
            if (filled($trackId)) {
                $query->where('track_id', $trackId);
            }
        } else {
            $query->where('plant_id', $plantId);
        }
        $query->where(function (Builder $options) use ($model, $historicalId): void {
            $options->where(function (Builder $active) use ($model): void {
                $active->where('active', true);
                if ($model === TrackSection::class) {
                    $active->whereHas('track', fn (Builder $track): Builder => $track->where('active', true));
                }
            })->orWhereKey($historicalId);
        });

        return $query->orderBy('name')->get()->mapWithKeys(fn (Model $location): array => [
            $location->id => ($location instanceof TrackSection ? $location->track->name.' / ' : '').$location->name,
        ])->all();
    }

    public function table(Table $table): Table
    {
        return $table->heading(fn (): string => 'Programa de trabajo — '.$this->program()->status->getLabel().' · Revisión '.$this->program()->revision)->modelLabel('partida')->pluralModelLabel('partidas')
            ->emptyStateHeading('Este servicio todavía no tiene programa de trabajo')
            ->emptyStateDescription('Añada partidas desde este servicio cuando tenga autorización para planificar.')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['track', 'section.track', 'trackSwitch']))
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('sort_order')->label('Orden')->sortable(),
                TextColumn::make('concept_code')->label('Código')->searchable(),
                TextColumn::make('concept_name')->label('Concepto')->searchable()->wrap(),
                TextColumn::make('suboption_name')->label('Subopción'),
                TextColumn::make('quantity')->label('Cantidad')->numeric(decimalPlaces: 2),
                TextColumn::make('unit_symbol')->label('Unidad'),
                TextColumn::make('status')->label('Estado')->badge()->formatStateUsing(fn (string $state): string => $state === 'cancelled' ? 'Cancelada' : 'Vigente'),
                TextColumn::make('location')->label('Ubicación')->state(fn (MaintenanceWorkProgramItem $record): string => $record->track?->name
                    ?? ($record->section ? $record->section->track->name.' / '.$record->section->name : null)
                    ?? $record->trackSwitch?->name ?? 'Por definir'),
                TextColumn::make('notes')->label('Observaciones')->wrap()->toggleable(),
            ])
            ->headerActions([
                Action::make('viewHistory')->label('Ver historial')
                    ->visible(fn (): bool => $this->program()->exists)
                    ->modalHeading('Historial de modificaciones del programa')
                    ->modalWidth('5xl')
                    ->modalContent(fn () => view('filament.maintenance-services.work-program-history', [
                        'service' => $this->getOwnerRecord(),
                        'program' => $this->program(),
                        'events' => $this->program()->events()->with(['creator', 'item'])->latest('id')->get(),
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Cerrar'),
                Action::make('activateProgram')->label('Activar programa')->requiresConfirmation()
                    ->visible(fn (): bool => $this->canManage() && $this->program()->status === MaintenanceWorkProgramStatus::Draft)
                    ->action(fn (): WorkProgram => app(MaintenanceWorkProgram::class)->activate(auth()->user(), $this->getOwnerRecord()->id)),
                Action::make('completeProgram')->label('Completar programa')->requiresConfirmation()
                    ->visible(fn (): bool => $this->canManage() && $this->program()->status === MaintenanceWorkProgramStatus::Active)
                    ->action(fn (): WorkProgram => app(MaintenanceWorkProgram::class)->complete(auth()->user(), $this->getOwnerRecord()->id)),
                CreateAction::make()->label('Añadir partida')
                    ->authorize(fn (): bool => $this->canManage())
                    ->using(fn (array $data): MaintenanceWorkProgramItem => app(MaintenanceWorkProgram::class)->save(auth()->user(), $this->getOwnerRecord()->id, $data)),
            ])
            ->recordActions([
                EditAction::make()->label('Editar partida')
                    ->authorize(fn (): bool => $this->canManage())
                    ->using(fn (MaintenanceWorkProgramItem $record, array $data): MaintenanceWorkProgramItem => app(MaintenanceWorkProgram::class)->save(auth()->user(), $this->getOwnerRecord()->id, $data, $record->id)),
                Action::make('cancel')->label('Cancelar partida')->requiresConfirmation()
                    ->visible(fn (MaintenanceWorkProgramItem $record): bool => $this->canManage() && $record->status === 'planned')
                    ->schema([Textarea::make('reason')->label('Motivo de cancelación')->maxLength(1000)
                        ->required(fn (): bool => $this->program()->status === MaintenanceWorkProgramStatus::Active)])
                    ->action(fn (MaintenanceWorkProgramItem $record, array $data): MaintenanceWorkProgramItem => app(MaintenanceWorkProgram::class)->cancel(auth()->user(), $this->getOwnerRecord()->id, $record->id, $data['reason'] ?? null)),
            ])->toolbarActions([]);
    }

    private function program(): WorkProgram
    {
        return $this->getOwnerRecord()->workProgram()->first() ?? new WorkProgram(['status' => MaintenanceWorkProgramStatus::Draft, 'revision' => 0]);
    }

    private function canManage(): bool
    {
        return $this->program()->status !== MaintenanceWorkProgramStatus::Completed
            && (auth()->user()?->can('create', [MaintenanceWorkProgramItem::class, $this->getOwnerRecord()]) ?? false);
    }

    private function requiresReprogrammingReason(?MaintenanceWorkProgramItem $record, Get $get): bool
    {
        if ($this->program()->status !== MaintenanceWorkProgramStatus::Active) {
            return false;
        }
        if (! $record) {
            return true;
        }

        foreach (['maintenance_activity_concept_id', 'maintenance_activity_suboption_id', 'maintenance_unit_id', 'quantity', 'track_id', 'track_section_id', 'track_switch_id'] as $field) {
            if (! $this->samePlanningValue($field, $record->getRawOriginal($field), $get($field))) {
                return true;
            }
        }

        return false;
    }

    private function samePlanningValue(string $field, mixed $current, mixed $submitted): bool
    {
        if ($field === 'quantity') {
            return number_format((float) $current, 2, '.', '') === number_format((float) $submitted, 2, '.', '');
        }

        return (string) ($current ?? '') === (string) ($submitted ?? '');
    }
}
