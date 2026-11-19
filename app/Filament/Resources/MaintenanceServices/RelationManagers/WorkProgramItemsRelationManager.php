<?php

namespace App\Filament\Resources\MaintenanceServices\RelationManagers;

use App\Filament\Resources\MaintenanceServices\Pages\EditMaintenanceService;
use App\Filament\Resources\MaintenanceServices\Pages\ViewMaintenanceService;
use App\MaintenanceWorkProgram;
use App\Models\MaintenanceActivityConcept;
use App\Models\MaintenanceActivitySuboption;
use App\Models\MaintenanceService;
use App\Models\MaintenanceUnit;
use App\Models\MaintenanceWorkProgramItem;
use App\Models\Track;
use App\Models\TrackSection;
use App\Models\TrackSwitch;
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
            && in_array($pageClass, [EditMaintenanceService::class, ViewMaintenanceService::class], true)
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
            Select::make('maintenance_activity_suboption_id')->label('Subopción')->searchable()
                ->options(fn (Get $get, ?MaintenanceWorkProgramItem $record): array => MaintenanceActivitySuboption::query()
                    ->where('maintenance_activity_concept_id', $get('maintenance_activity_concept_id'))
                    ->where(fn (Builder $query): Builder => $query->where('active', true)->orWhereKey($record?->maintenance_activity_suboption_id))
                    ->orderBy('name')->pluck('name', 'id')->all()),
            Select::make('maintenance_unit_id')->label('Unidad de medida')->required()->searchable()
                ->helperText('Se sugiere la unidad del concepto; no se realizan conversiones.')
                ->options(fn (?MaintenanceWorkProgramItem $record): array => MaintenanceUnit::query()
                    ->where(fn (Builder $query): Builder => $query->where('active', true)->orWhereKey($record?->maintenance_unit_id))
                    ->orderBy('name')->get()->mapWithKeys(fn (MaintenanceUnit $unit): array => [$unit->id => $unit->name.' ('.$unit->symbol.')'])->all()),
            TextInput::make('quantity')->label('Cantidad programada')->numeric()->required()->minValue(0.01)->maxValue(9999999999.99)->step(0.01)->rules(['decimal:0,2']),
            Select::make('track_id')->label('Vía prevista')->searchable()
                ->options(fn (?MaintenanceWorkProgramItem $record): array => $this->locations(Track::class, $record?->track_id)),
            Select::make('track_section_id')->label('Tramo previsto')->searchable()
                ->options(fn (?MaintenanceWorkProgramItem $record): array => $this->locations(TrackSection::class, $record?->track_section_id)),
            Select::make('track_switch_id')->label('Cambio previsto')->searchable()
                ->helperText('Seleccione solo una ubicación. Puede dejarla pendiente de definición.')
                ->options(fn (?MaintenanceWorkProgramItem $record): array => $this->locations(TrackSwitch::class, $record?->track_switch_id)),
            TextInput::make('sort_order')->label('Orden')->integer()->required()->minValue(0)->maxValue(2147483647)->default(0),
            Textarea::make('notes')->label('Observaciones')->maxLength(5000)->columnSpanFull(),
        ]);
    }

    /** @param class-string<Model> $model @return array<int, string> */
    private function locations(string $model, ?int $historicalId): array
    {
        $plantId = $this->getOwnerRecord()->plant_id;
        $query = $model::query();
        if ($model === TrackSection::class) {
            $query->with('track')->whereHas('track', fn (Builder $track): Builder => $track->where('plant_id', $plantId));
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
        return $table->heading('Programa de trabajo')->modelLabel('partida')->pluralModelLabel('partidas')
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
                TextColumn::make('location')->label('Ubicación')->state(fn (MaintenanceWorkProgramItem $record): string => $record->track?->name
                    ?? ($record->section ? $record->section->track->name.' / '.$record->section->name : null)
                    ?? $record->trackSwitch?->name ?? 'Por definir'),
                TextColumn::make('notes')->label('Observaciones')->wrap()->toggleable(),
            ])
            ->headerActions([
                CreateAction::make()->label('Añadir partida')
                    ->authorize(fn (): bool => auth()->user()?->can('create', [MaintenanceWorkProgramItem::class, $this->getOwnerRecord()]) ?? false)
                    ->using(fn (array $data): MaintenanceWorkProgramItem => app(MaintenanceWorkProgram::class)->save(auth()->user(), $this->getOwnerRecord()->id, $data)),
            ])
            ->recordActions([
                EditAction::make()->label('Editar partida')
                    ->using(fn (MaintenanceWorkProgramItem $record, array $data): MaintenanceWorkProgramItem => app(MaintenanceWorkProgram::class)->save(auth()->user(), $this->getOwnerRecord()->id, $data, $record->id)),
            ])->toolbarActions([]);
    }
}
