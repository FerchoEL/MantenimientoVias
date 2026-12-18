<?php

namespace App\Filament\Resources\MaintenanceServices\RelationManagers;

use App\InventoryEntryRegistration;
use App\InventoryExitRegistration;
use App\InventoryMovementType;
use App\MaintenanceActivityCapture;
use App\MaintenanceActivityEvidenceUpload;
use App\MaterialType;
use App\Models\InventoryMovement;
use App\Models\MaintenanceActivity;
use App\Models\MaintenanceActivityConcept;
use App\Models\MaintenanceActivityProgress;
use App\Models\MaintenanceActivitySuboption;
use App\Models\MaintenanceService;
use App\Models\MaintenanceUnit;
use App\Models\MaintenanceWorkProgramItem;
use App\Models\Material;
use App\Models\Track;
use App\Models\TrackSection;
use App\Models\TrackSwitch;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class ActivitiesRelationManager extends RelationManager
{
    protected static string $relationship = 'activities';

    protected static ?string $title = 'Actividades';

    public function getDefaultActionUrlIdentifier(): ?string
    {
        return 'activities';
    }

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
                    $set('maintenance_activity_concept_id', null);
                    $set('maintenance_activity_suboption_id', null);
                    $set('maintenance_unit_id', $item?->maintenance_unit_id);
                    $set('location_type', $item?->track_switch_id ? 'switch' : ($item?->track_id || $item?->track_section_id ? 'track' : null));
                    $set('selected_track_id', $item?->track_id ?? $item?->section?->track_id);
                    $set('track_id', $item?->track_section_id ? null : $item?->track_id);
                    $set('track_section_id', $item?->track_section_id);
                    $set('track_switch_id', $item?->track_switch_id);
                    $set('deviation_reason', null);
                }),
            Select::make('maintenance_activity_concept_id')->label('Concepto no programado')->searchable()->live()
                ->required(fn (Get $get): bool => blank($get('maintenance_work_program_item_id')))
                ->visible(fn (Get $get): bool => blank($get('maintenance_work_program_item_id')))
                ->options(fn (): array => MaintenanceActivityConcept::query()->activeOrdered()->get()->mapWithKeys(fn ($concept): array => [$concept->id => trim(($concept->code ? $concept->code.' — ' : '').$concept->name)])->all())
                ->afterStateUpdated(function (Set $set, mixed $state): void {
                    $set('maintenance_activity_suboption_id', null);
                    $concept = MaintenanceActivityConcept::query()->find($state);
                    $set('maintenance_unit_id', $concept?->unit?->active ? $concept->maintenance_unit_id : null);
                }),
            Select::make('maintenance_activity_suboption_id')->label('Subopción')->searchable()
                ->options(fn (Get $get): array => MaintenanceActivitySuboption::query()->where('maintenance_activity_concept_id', $get('maintenance_activity_concept_id'))->where('active', true)->orderBy('name')->pluck('name', 'id')->all()),
            Select::make('maintenance_unit_id')->label('Unidad')->searchable()->required()
                ->options(fn (): array => MaintenanceUnit::query()->activeOrdered()->get()->mapWithKeys(fn ($unit): array => [$unit->id => $unit->name.' ('.$unit->symbol.')'])->all()),
            TextInput::make('quantity')->label('Cantidad realizada')->numeric()->required()->minValue(0.01)->step(0.01),
            Radio::make('completion')->label('¿Terminaste este trabajo?')->options(['completed' => 'Sí, quedó terminado', 'in_progress' => 'No, continuará otro día'])->default('completed')->required()->inline(),
            Select::make('location_type')->label('Ubicación del trabajo')->options(['track' => 'Vía', 'switch' => 'Cambio de vía'])->required()->live()
                ->afterStateUpdated(function (Set $set, mixed $state): void {
                    if ($state !== 'track') {
                        $set('selected_track_id', null);
                        $set('track_id', null);
                        $set('track_section_id', null);
                    }
                    if ($state !== 'switch') {
                        $set('track_switch_id', null);
                    }
                }),
            Select::make('selected_track_id')->label('Vía')->searchable()->live()->required(fn (Get $get): bool => $get('location_type') === 'track')->visible(fn (Get $get): bool => $get('location_type') === 'track')
                ->options(fn (): array => Track::query()->where('plant_id', $this->getOwnerRecord()->plant_id)->where('active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->afterStateUpdated(function (Set $set, mixed $state): void {
                    $set('track_id', null);
                    $set('track_section_id', null);
                    $set('track_switch_id', null);
                }),
            Select::make('track_section_id')->label('Tramo')->searchable()->required(fn (Get $get): bool => $get('location_type') === 'track')->visible(fn (Get $get): bool => $get('location_type') === 'track')
                ->options(fn (Get $get): array => TrackSection::query()->where('track_id', $get('selected_track_id'))->where('active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->afterStateUpdated(function (Set $set, mixed $state): void {
                    if ($state !== null) {
                        $set('track_id', null);
                    }
                }),
            Select::make('track_switch_id')->label('Cambio de vía')->searchable()->required(fn (Get $get): bool => $get('location_type') === 'switch')->visible(fn (Get $get): bool => $get('location_type') === 'switch')
                ->options(fn (): array => TrackSwitch::query()->where('plant_id', $this->getOwnerRecord()->plant_id)->where('active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->afterStateUpdated(function (Set $set, mixed $state): void {
                    if ($state !== null) {
                        $set('selected_track_id', null);
                        $set('track_id', null);
                        $set('track_section_id', null);
                    }
                }),
            Select::make('responsible_id')->label('Responsable')->required()->default(fn (): ?int => auth()->id())->searchable()->options(fn (): array => User::query()->orderBy('name')->pluck('name', 'id')->all()),
            Textarea::make('deviation_reason')->label('Motivo de actividad no programada')->visible(fn (Get $get): bool => blank($get('maintenance_work_program_item_id')))
                ->required(fn (Get $get): bool => blank($get('maintenance_work_program_item_id')))->maxLength(65535)->columnSpanFull(),
            Textarea::make('notes')->label('Observaciones')->maxLength(5000)->columnSpanFull(),
            Section::make('Evidencias fotográficas')->schema([
                FileUpload::make('photos')->label('Fotografías')->multiple()->maxFiles(2)
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->maxSize((int) config('maintenance.evidence.max_upload_kilobytes'))
                    ->storeFiles(false)->previewable()->helperText('Opcional: hasta 2 fotografías JPEG, PNG o WebP; máximo 10 MiB por archivo. En teléfono, usa el selector para tomar una fotografía o elegir una existente.'),
            ])->columnSpanFull(),
            $this->materialsUsedSection(),
            $this->materialsRecoveredSection(),
        ]);
    }

    private function materialsUsedSection(): Section
    {
        return Section::make('Materiales utilizados')
            ->description('Opcional. Cada partida agregada aquí representa un consumo nuevo; los consumos anteriores no se vuelven a descontar.')
            ->visible(fn (): bool => auth()->user()?->can('operate', [$this->getOwnerRecord(), InventoryExitRegistration::PERMISSION]) ?? false)
            ->schema([
                Repeater::make('materials_used')
                    ->label('Consumos nuevos')
                    ->schema([
                        Select::make('material_id')
                            ->label('Material habilitado')
                            ->searchable()
                            ->live()
                            ->required()
                            ->getSearchResultsUsing(fn (string $search): array => $this->availableMaterialSearchResults($search))
                            ->getOptionLabelUsing(fn (mixed $value): ?string => $this->availableMaterialOptionLabel($value)),
                        TextInput::make('quantity')
                            ->label('Cantidad utilizada')
                            ->numeric()
                            ->required()
                            ->minValue(0.001)
                            ->step(0.001),
                        Placeholder::make('available_quantity')
                            ->label('Existencia disponible')
                            ->content(fn (Get $get): string => $this->availableMaterialQuantity($get('material_id'))),
                        Textarea::make('observations')
                            ->label('Observaciones del consumo')
                            ->rows(2)
                            ->maxLength(65535)
                            ->columnSpanFull(),
                    ])
                    ->columns(3)
                    ->defaultItems(0)
                    ->addActionLabel('Agregar material')
                    ->reorderable(false),
            ])
            ->columnSpanFull();
    }

    private function materialsRecoveredSection(): Section
    {
        return Section::make('Materiales recuperados')
            ->description('Opcional. Registra materiales R activos y habilitados para la Planta. Si no tienen saldo previo en este Servicio, el primer recobro crea su saldo operativo desde 0.000; el inventario inicial aprobado no se modifica.')
            ->visible(fn (): bool => auth()->user()?->can('operate', [$this->getOwnerRecord(), InventoryEntryRegistration::PERMISSION]) ?? false)
            ->schema([
                Repeater::make('materials_recovered')
                    ->label('Recobros nuevos')
                    ->schema([
                        Select::make('material_id')
                            ->label('Material de Recobro (R)')
                            ->searchable()
                            ->live()
                            ->required()
                            ->getSearchResultsUsing(fn (string $search): array => $this->recoveryMaterialSearchResults($search))
                            ->getOptionLabelUsing(fn (mixed $value): ?string => $this->recoveryMaterialOptionLabel($value)),
                        TextInput::make('quantity')
                            ->label('Cantidad recuperada')
                            ->numeric()
                            ->required()
                            ->minValue(0.001)
                            ->step(0.001),
                        Textarea::make('observations')
                            ->label('Observaciones del recobro')
                            ->rows(2)
                            ->maxLength(65535)
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->defaultItems(0)
                    ->addActionLabel('Agregar material recuperado')
                    ->reorderable(false),
            ])
            ->columnSpanFull();
    }

    /** @return Builder<Material> */
    private function recoveryMaterialsQuery(): Builder
    {
        return Material::query()
            ->where('is_active', true)
            ->where('type', MaterialType::Recobro->value);
    }

    /** @return array<int|string, string> */
    private function recoveryMaterialSearchResults(string $search): array
    {
        return $this->recoveryMaterialsQuery()
            ->where(fn (Builder $query): Builder => $query
                ->where('code', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%"))
            ->with('unit')
            ->orderBy('code')
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (Material $material): array => [$material->getKey() => $this->recoveryMaterialLabel($material)])
            ->all();
    }

    private function recoveryMaterialOptionLabel(mixed $materialId): ?string
    {
        if (blank($materialId)) {
            return null;
        }

        $material = $this->recoveryMaterialsQuery()->with('unit')->whereKey($materialId)->first();

        return $material === null ? null : $this->recoveryMaterialLabel($material);
    }

    private function recoveryMaterialLabel(Material $material): string
    {
        $plantEnabled = $material->plantMaterials()
            ->where('plant_id', $this->getOwnerRecord()->plant_id)
            ->where('is_enabled', true)
            ->exists();
        $serviceHasBalance = $material->serviceMaterialBalances()
            ->where('maintenance_service_id', $this->getOwnerRecord()->getKey())
            ->exists();
        $availability = ! $plantEnabled
            ? ' — No habilitado para la Planta'
            : (! $serviceHasBalance ? ' — Primer recobro inicia en 0.000' : '');

        return trim(sprintf('%s — %s (%s)%s', $material->code, $material->name, $material->unit?->symbol ?? '', $availability));
    }

    /** @return Builder<Material> */
    private function availableMaterialsQuery(): Builder
    {
        $service = $this->getOwnerRecord();

        return Material::query()
            ->where('is_active', true)
            ->whereHas('plantMaterials', fn (Builder $query): Builder => $query
                ->where('plant_id', $service->plant_id)
                ->where('is_enabled', true))
            ->whereHas('serviceMaterialBalances', fn (Builder $query): Builder => $query
                ->where('maintenance_service_id', $service->getKey())
                ->where('quantity', '>', 0));
    }

    /** @return array<int|string, string> */
    private function availableMaterialSearchResults(string $search): array
    {
        $materials = $this->availableMaterialsQuery()
            ->where(fn (Builder $query): Builder => $query
                ->where('code', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%"))
            ->with('unit')
            ->orderBy('code')
            ->limit(50)
            ->get();
        $balances = $this->getOwnerRecord()->serviceMaterialBalances()
            ->whereIn('material_id', $materials->modelKeys())
            ->pluck('quantity', 'material_id');

        return $materials->mapWithKeys(fn (Material $material): array => [
            $material->getKey() => $this->materialOptionLabel($material, $balances->get($material->getKey())),
        ])->all();
    }

    private function availableMaterialOptionLabel(mixed $materialId): ?string
    {
        if (blank($materialId)) {
            return null;
        }

        $material = $this->availableMaterialsQuery()->with('unit')->whereKey($materialId)->first();

        if ($material === null) {
            return null;
        }

        $quantity = $this->getOwnerRecord()->serviceMaterialBalances()
            ->where('material_id', $material->getKey())
            ->value('quantity');

        return $this->materialOptionLabel($material, $quantity);
    }

    private function materialOptionLabel(Material $material, mixed $quantity): string
    {
        return trim(sprintf('%s — %s | Disponible: %s %s',
            $material->code,
            $material->name,
            $quantity ?? '0.000',
            $material->unit?->symbol ?? '',
        ));
    }

    private function availableMaterialQuantity(mixed $materialId): string
    {
        if (blank($materialId)) {
            return 'Seleccione un material para consultar su existencia.';
        }

        $balance = $this->getOwnerRecord()->serviceMaterialBalances()
            ->where('material_id', $materialId)
            ->whereHas('material', fn (Builder $query): Builder => $query
                ->where('is_active', true)
                ->whereHas('plantMaterials', fn (Builder $plantMaterials): Builder => $plantMaterials
                    ->where('plant_id', $this->getOwnerRecord()->plant_id)
                    ->where('is_enabled', true)))
            ->first();

        if ($balance === null) {
            return 'Material no disponible para el Servicio.';
        }

        $material = Material::query()->with('unit')->find($balance->material_id);

        return sprintf('%s %s', $balance->quantity, $material?->unit?->symbol ?? '');
    }

    private function materialConsumptionHistory(MaintenanceActivity $activity): HtmlString
    {
        $movements = $activity->inventoryMovements()
            ->with(['balance.material.unit', 'period'])
            ->whereIn('type', [InventoryMovementType::Exit->value, InventoryMovementType::Entry->value])
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get();

        if ($movements->isEmpty()) {
            return new HtmlString('Esta actividad no tiene consumos de material registrados.');
        }

        $lines = $movements->map(function (InventoryMovement $movement): string {
            $material = $movement->balance->material;

            $operation = $movement->type === InventoryMovementType::Exit ? 'Consumo' : 'Recobro';

            return sprintf('%s: %s — %s (%s) — %s %s — Periodo %s',
                e($operation),
                e($movement->occurred_at->format('d/m/Y')),
                e($material->code),
                e($material->name),
                e($movement->quantity),
                e($material->unit?->symbol ?? ''),
                e($movement->period->start_date->format('d/m/Y').' – '.$movement->period->end_date->format('d/m/Y')),
            );
        });

        return new HtmlString($lines->implode('<br>'));
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['responsible', 'progresses.capturer', 'progresses.evidences', 'track', 'section.track', 'trackSwitch'])
            ->orderByDesc(MaintenanceActivityProgress::query()->select('execution_date')->whereColumn('maintenance_activity_id', 'maintenance_activities.id')->orderByDesc('execution_date')->orderByDesc('id')->limit(1)))
            ->columns([
                TextColumn::make('execution_date')->label('Último avance')->state(fn (MaintenanceActivity $record): ?string => $record->progresses->sortByDesc('execution_date')->first()?->execution_date?->format('d/m/Y')),
                TextColumn::make('concept_name')->label('Concepto')->searchable()->wrap(), TextColumn::make('suboption_name')->label('Subopción'),
                TextColumn::make('responsible.name')->label('Responsable'),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending' => 'Pendiente',
                        'in_progress' => 'En proceso',
                        'completed' => 'Completada',
                        default => $state,
                    }),
                TextColumn::make('origin')->label('Origen')->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'programmed' ? 'Programada' : 'No programada'),
                TextColumn::make('program_item_reference')->label('Partida programada')->state(function (MaintenanceActivity $record): string {
                    if ($record->maintenance_work_program_item_id === null) {
                        return 'Sin partida programada';
                    }

                    $snapshot = $record->program_snapshot ?? [];
                    $reference = trim(collect([
                        'Partida #'.$record->maintenance_work_program_item_id,
                        $snapshot['concept_code'] ?? $record->concept_code,
                        $snapshot['concept_name'] ?? $record->concept_name,
                    ])->filter()->implode(' — '));

                    return $reference;
                })->wrap(),
                TextColumn::make('quantity')->label('Última cantidad')->state(fn (MaintenanceActivity $record): ?string => $record->progresses->sortByDesc('execution_date')->first()?->quantity), TextColumn::make('unit_symbol')->label('Unidad'),
                TextColumn::make('total_executed')->label('Total acumulado')->state(fn (MaintenanceActivity $record): string => number_format((float) $record->progresses->sum('quantity'), 2).' '.$record->unit_symbol),
                TextColumn::make('location')->label('Vía/Cambio')->state(fn (MaintenanceActivity $record): string => $record->track?->name
                    ?? $record->section?->track->name
                    ?? $record->trackSwitch?->name
                    ?? 'Sin ubicación histórica'),
                TextColumn::make('section')->label('Tramo')->state(fn (MaintenanceActivity $record): ?string => $record->section?->name),
                TextColumn::make('progresses')->label('Avances')->state(fn (MaintenanceActivity $record): array => $record->progresses->sortBy('execution_date')->map(fn (MaintenanceActivityProgress $progress): string => collect([
                    $progress->execution_date->format('d/m/Y'),
                    number_format((float) $progress->quantity, 2).' '.$record->unit_symbol,
                    $progress->capturer?->name,
                    $progress->notes,
                ])->filter()->implode(' — '))->values()->all())->listWithLineBreaks()->wrap(),
                TextColumn::make('deviation_reason')->label('Motivo de desviación')->wrap(),
                TextColumn::make('notes')->label('Observaciones')->wrap()->toggleable(),
            ])
            ->stackedOnMobile()
            ->headerActions([
                CreateAction::make()->label('Registrar actividad diaria')->modalSubmitActionLabel('Guardar actividad')->createAnother(true)
                    ->createAnotherAction(fn (Action $action): Action => $action->label('Guardar y agregar otra'))
                    ->preserveFormDataWhenCreatingAnother(['execution_date', 'responsible_id'])
                    ->authorize(fn (): bool => auth()->user()?->can('create', [MaintenanceActivity::class, $this->getOwnerRecord()]) ?? false)
                    ->using(function (array $data): MaintenanceActivity {
                        try {
                            $photos = array_values($data['photos'] ?? []);
                            $materialsUsed = array_values($data['materials_used'] ?? []);
                            $materialsRecovered = array_values($data['materials_recovered'] ?? []);
                            unset($data['photos'], $data['materials_used'], $data['materials_recovered']);

                            return app(MaintenanceActivityCapture::class)->createWithPhotos(auth()->user(), $this->getOwnerRecord()->id, $data, $photos, $materialsUsed, $materialsRecovered);
                        } catch (ValidationException $exception) {
                            Notification::make()->title($exception->validator->errors()->first())->danger()->send();

                            throw $exception;
                        }
                    }),
            ])->recordActions([
                Action::make('addPhotos')->label('Agregar fotografías')->modalHeading('Agregar fotografías')->modalSubmitActionLabel('Guardar fotografías')
                    ->authorize(fn (MaintenanceActivity $record): bool => auth()->user()?->can('create', [MaintenanceActivity::class, $this->getOwnerRecord()]) ?? false)
                    ->fillForm(fn (MaintenanceActivity $record): array => [
                        'activity_context' => $record->concept_name,
                        'service_context' => $this->getOwnerRecord()->name,
                    ])
                    ->schema([
                        TextInput::make('activity_context')->label('Actividad')->disabled()->dehydrated(false),
                        TextInput::make('service_context')->label('Servicio')->disabled()->dehydrated(false),
                        Select::make('maintenance_activity_progress_id')->label('Avance')->required()->live()
                            ->options(fn (MaintenanceActivity $record): array => $record->progresses()->with(['capturer', 'evidences'])->orderByDesc('execution_date')->orderByDesc('id')->get()->mapWithKeys(fn (MaintenanceActivityProgress $progress): array => [$progress->id => collect([
                                $progress->execution_date->format('d/m/Y'),
                                number_format((float) $progress->quantity, 2).' '.$record->unit_symbol,
                                $progress->capturer?->name,
                                $progress->evidences->count().' de 2 fotografías',
                            ])->filter()->implode(' — ')])->all()),
                        Placeholder::make('photo_capacity')->label('Capacidad disponible')->content(function (MaintenanceActivity $record, Get $get): string {
                            $progress = $record->progresses()->withCount('evidences')->find($get('maintenance_activity_progress_id'));
                            $activityCount = $record->evidences()->count();

                            return $progress === null
                                ? 'Seleccione un avance para consultar su capacidad.'
                                : sprintf('Avance: %d de 2. Actividad: %d de 4 fotografías.', $progress->evidences_count, $activityCount);
                        }),
                        FileUpload::make('photos')->label('Fotografías')->multiple()->required()->maxFiles(2)
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->maxSize((int) config('maintenance.evidence.max_upload_kilobytes'))
                            ->storeFiles(false)->previewable()->helperText('JPEG, PNG o WebP; máximo 10 MiB por fotografía. En teléfono, usa el selector para tomar una fotografía o elegir una existente. Los límites definitivos se validan al guardar.'),
                    ])
                    ->action(function (MaintenanceActivity $record, array $data): void {
                        try {
                            app(MaintenanceActivityEvidenceUpload::class)->upload(
                                auth()->user(),
                                $this->getOwnerRecord()->id,
                                $record->id,
                                (int) $data['maintenance_activity_progress_id'],
                                array_values($data['photos'] ?? []),
                            );
                        } catch (ValidationException $exception) {
                            Notification::make()->title($exception->validator->errors()->first())->danger()->send();

                            throw $exception;
                        }
                    }),
                Action::make('viewPhotos')->label('Ver fotografías')->modalHeading('Fotografías de la actividad')->modalSubmitAction(false)->modalCancelActionLabel('Cerrar')
                    ->authorize(fn (MaintenanceActivity $record): bool => auth()->user()?->can('view', $record) ?? false)
                    ->schema([
                        Placeholder::make('photo_capacity')->label('Capacidad')->content(fn (MaintenanceActivity $record): string => sprintf('%d de 4 fotografías utilizadas.', $record->evidences()->count())),
                        Placeholder::make('photos')->label('Fotografías registradas')->content(function (MaintenanceActivity $record): HtmlString {
                            $photos = $record->evidences()->with(['progress', 'uploadedBy'])->orderBy('created_at')->get();
                            if ($photos->isEmpty()) {
                                return new HtmlString('Esta actividad no tiene fotografías registradas.');
                            }

                            $links = $photos->map(function ($evidence) use ($record): string {
                                $link = e(route('maintenance-activity-evidences.show', $evidence));
                                $thumbnail = $evidence->thumbnail_path === null ? 'Abrir fotografía' : sprintf(
                                    '<img src="%s" alt="Miniatura de fotografía %d" loading="lazy" style="max-width: 320px; height: auto;">',
                                    e(route('maintenance-activity-evidences.thumbnail', $evidence)),
                                    $evidence->id,
                                );

                                return sprintf(
                                    '<p><a href="%s" target="_blank" rel="noopener">%s</a><br>Fotografía %d — avance %s, %s %s — %s</p>',
                                    $link,
                                    $thumbnail,
                                    $evidence->id,
                                    e($evidence->progress->execution_date->format('d/m/Y')),
                                    number_format((float) $evidence->progress->quantity, 2),
                                    e($record->unit_symbol),
                                    e($evidence->uploadedBy->name),
                                );
                            })->implode('');

                            return new HtmlString($links);
                        }),
                    ]),
                Action::make('addProgress')->label('Agregar avance')->modalHeading('Agregar avance')->modalSubmitActionLabel('Guardar avance')
                    ->authorize(fn (MaintenanceActivity $record): bool => in_array($record->status, ['pending', 'in_progress'], true) && (auth()->user()?->can('create', [MaintenanceActivity::class, $this->getOwnerRecord()]) ?? false))
                    ->fillForm(fn (MaintenanceActivity $record): array => [
                        'activity_context' => $record->concept_name,
                        'unit_context' => trim($record->unit_name.' ('.$record->unit_symbol.')'),
                        'location_context' => $record->track_name ?? $record->track_section_name ?? $record->track_switch_name ?? 'Sin ubicación histórica',
                        'responsible_context' => auth()->user()?->name,
                        'execution_date' => now()->toDateString(),
                    ])
                    ->schema([
                        TextInput::make('activity_context')->label('Actividad')->disabled()->dehydrated(false),
                        TextInput::make('unit_context')->label('Unidad')->disabled()->dehydrated(false),
                        TextInput::make('location_context')->label('Ubicación')->disabled()->dehydrated(false),
                        TextInput::make('responsible_context')->label('Responsable de captura')->disabled()->dehydrated(false),
                        DatePicker::make('execution_date')->label('Fecha de ejecución')->required(),
                        TextInput::make('quantity')->label('Cantidad realizada')->numeric()->required()->minValue(0.01)->step(0.01),
                        Radio::make('completion')->label('¿Terminaste este trabajo?')->options(['completed' => 'Sí, quedó terminado', 'in_progress' => 'No, continuará otro día'])->default('completed')->required()->inline(),
                        Textarea::make('notes')->label('Observaciones')->maxLength(5000)->columnSpanFull(),
                        Section::make('Evidencias fotográficas')->schema([
                            Placeholder::make('photo_capacity')->label('Capacidad disponible')->content(fn (MaintenanceActivity $record): string => sprintf('%d de 4 fotografías utilizadas.', $record->evidences()->count())),
                            FileUpload::make('photos')->label('Fotografías')->multiple()->maxFiles(function (MaintenanceActivity $record): int {
                                return $record->evidences()->count() === 3 ? 1 : 2;
                            })
                                ->disabled(fn (MaintenanceActivity $record): bool => $record->evidences()->count() >= 4)
                                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                                ->maxSize((int) config('maintenance.evidence.max_upload_kilobytes'))
                                ->storeFiles(false)->previewable()->helperText('Opcional: hasta 2 fotografías por avance. El máximo de la actividad es 4. En teléfono, usa el selector para tomar una fotografía o elegir una existente.'),
                        ])->columnSpanFull(),
                        Placeholder::make('previous_materials_used')
                            ->label('Consumos y recobros anteriores (solo lectura)')
                            ->content(fn (MaintenanceActivity $record): HtmlString => $this->materialConsumptionHistory($record))
                            ->columnSpanFull(),
                        $this->materialsUsedSection(),
                        $this->materialsRecoveredSection(),
                    ])
                    ->action(function (MaintenanceActivity $record, array $data): void {
                        try {
                            $photos = array_values($data['photos'] ?? []);
                            $materialsUsed = array_values($data['materials_used'] ?? []);
                            $materialsRecovered = array_values($data['materials_recovered'] ?? []);
                            unset($data['photos'], $data['materials_used'], $data['materials_recovered']);

                            app(MaintenanceActivityCapture::class)->addProgressWithPhotos(auth()->user(), $this->getOwnerRecord()->id, $record->id, $data, $photos, $materialsUsed, $materialsRecovered);
                        } catch (ValidationException $exception) {
                            Notification::make()->title($exception->validator->errors()->first())->danger()->send();

                            throw $exception;
                        }
                    }),
                Action::make('complete')->label('Finalizar actividad')->color('success')->requiresConfirmation()
                    ->modalHeading('Finalizar actividad')->modalDescription('Confirma que el trabajo quedó terminado. No se registrará una cantidad adicional.')
                    ->modalSubmitActionLabel('Sí, finalizar actividad')
                    ->authorize(fn (MaintenanceActivity $record): bool => in_array($record->status, ['pending', 'in_progress'], true) && (auth()->user()?->can('create', [MaintenanceActivity::class, $this->getOwnerRecord()]) ?? false))
                    ->action(function (MaintenanceActivity $record): void {
                        try {
                            app(MaintenanceActivityCapture::class)->complete(auth()->user(), $this->getOwnerRecord()->id, $record->id);
                        } catch (ValidationException $exception) {
                            Notification::make()->title($exception->validator->errors()->first())->danger()->send();

                            throw $exception;
                        }
                    }),
            ])->toolbarActions([]);
    }
}
