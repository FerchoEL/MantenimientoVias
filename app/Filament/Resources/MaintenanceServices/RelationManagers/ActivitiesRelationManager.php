<?php

namespace App\Filament\Resources\MaintenanceServices\RelationManagers;

use App\MaintenanceActivityCapture;
use App\Models\MaintenanceActivity;
use App\Models\MaintenanceActivityConcept;
use App\Models\MaintenanceService;
use App\Models\MaintenanceUnit;
use App\Models\MaintenanceWorkProgramItem;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class ActivitiesRelationManager extends RelationManager
{
    protected static string $relationship = 'activities';

    protected static ?string $title = 'Actividades';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof MaintenanceService && (auth()->user()?->can('view', $ownerRecord) ?? false);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            DatePicker::make('execution_date')->label('Fecha de ejecución')->required()->default(now()),
            Select::make('maintenance_work_program_item_id')->label('Partida programada')->searchable()->live()
                ->options(fn (): array => $this->getOwnerRecord()->workProgramItems()->where('status', 'planned')->orderBy('sort_order')->get()->mapWithKeys(fn (MaintenanceWorkProgramItem $item): array => [$item->id => trim(($item->concept_code ? $item->concept_code.' — ' : '').$item->concept_name)])->all())
                ->afterStateUpdated(function (Set $set, mixed $state): void {
                    $item = MaintenanceWorkProgramItem::query()->find($state);
                    $set('maintenance_activity_concept_id', $item?->maintenance_activity_concept_id);
                    $set('maintenance_activity_suboption_id', $item?->maintenance_activity_suboption_id);
                    $set('maintenance_unit_id', $item?->maintenance_unit_id);
                    $set('track_id', $item?->track_id);
                    $set('track_section_id', $item?->track_section_id);
                    $set('track_switch_id', $item?->track_switch_id);
                }),
            Select::make('maintenance_activity_concept_id')->label('Concepto no programado')->searchable()
                ->options(fn (): array => MaintenanceActivityConcept::query()->activeOrdered()->get()->mapWithKeys(fn ($concept): array => [$concept->id => trim(($concept->code ? $concept->code.' — ' : '').$concept->name)])->all()),
            Select::make('maintenance_unit_id')->label('Unidad')->searchable()->options(fn (): array => MaintenanceUnit::query()->activeOrdered()->get()->mapWithKeys(fn ($unit): array => [$unit->id => $unit->name.' ('.$unit->symbol.')'])->all()),
            TextInput::make('quantity')->label('Cantidad realizada')->numeric()->required()->minValue(0.01)->step(0.01),
            Select::make('responsible_id')->label('Responsable')->required()->searchable()->options(fn (): array => User::query()->orderBy('name')->pluck('name', 'id')->all()),
            Textarea::make('notes')->label('Observaciones')->maxLength(5000)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->with('progresses'))
            ->columns([
                TextColumn::make('execution_date')->label('Fecha')->state(fn (MaintenanceActivity $record): ?string => $record->progresses->first()?->execution_date?->format('d/m/Y')),
                TextColumn::make('concept_name')->label('Concepto')->searchable()->wrap(), TextColumn::make('suboption_name')->label('Subopción'),
                TextColumn::make('responsible.name')->label('Responsable'), TextColumn::make('status')->label('Estado')->badge(),
                TextColumn::make('quantity')->label('Cantidad realizada')->state(fn (MaintenanceActivity $record): ?string => $record->progresses->first()?->quantity), TextColumn::make('unit_symbol')->label('Unidad'),
            ])->headerActions([
                CreateAction::make()->label('Registrar actividad diaria')->modalSubmitActionLabel('Guardar actividad')->createAnother(false)
                    ->authorize(fn (): bool => auth()->user()?->can('create', [MaintenanceActivity::class, $this->getOwnerRecord()]) ?? false)
                    ->using(function (array $data): MaintenanceActivity {
                        try {
                            return app(MaintenanceActivityCapture::class)->create(auth()->user(), $this->getOwnerRecord()->id, $data);
                        } catch (ValidationException $exception) {
                            Notification::make()->title($exception->validator->errors()->first())->danger()->send();

                            throw $exception;
                        }
                    }),
            ])->recordActions([])->toolbarActions([]);
    }
}
