<?php

namespace App\Filament\Supervisor\Resources\MaintenanceServices\Pages;

use App\Filament\Supervisor\Resources\MaintenanceServices\MaintenanceServiceResource;
use App\InventoryLiftingCapture;
use App\InventoryLiftingReview;
use App\InventoryLiftingStatus;
use App\Models\InventoryLifting;
use App\Models\InventoryLiftingEvent;
use App\Models\MaintenanceService;
use App\Models\Material;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;

class ManageInventoryLifting extends Page
{
    use InteractsWithRecord;

    protected static string $resource = MaintenanceServiceResource::class;

    protected string $view = 'filament.supervisor.resources.maintenance-services.pages.manage-inventory-lifting';

    /** @var array<string, mixed> */
    public array $data = [];

    #[Locked]
    public ?int $liftingId = null;

    #[Locked]
    public int $revision = 1;

    #[Locked]
    public int $draftVersion = 0;

    #[Locked]
    public ?string $liftingStatus = null;

    #[Locked]
    public ?int $editingLineIndex = null;

    /** @var array{quantity: string, observations: ?string} */
    public array $editCountData = ['quantity' => '', 'observations' => null];

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->refreshFromDomain();
    }

    public function hydrate(): void
    {
        $this->currentUser();
        $this->capture()->show($this->currentUser(), (int) $this->getRecord()->getKey());
    }

    public function getTitle(): string
    {
        return 'Inventario inicial';
    }

    public function getBreadcrumb(): string
    {
        return 'Inventario inicial';
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Datos del levantamiento')
                    ->schema([
                        DatePicker::make('counted_at')
                            ->label('Fecha del levantamiento')
                            ->required(),
                        Textarea::make('observations')
                            ->label('Observaciones generales')
                            ->rows(3)
                            ->columnSpanFull(),
                    ])
                    ->columns(2),
            ])
            ->statePath('data');
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('addCount')
                ->label('Agregar conteo')
                ->icon(Heroicon::OutlinedPlus)
                ->color('primary')
                ->schema([
                    Select::make('material_id')
                        ->label('Material')
                        ->searchable()
                        ->required()
                        ->searchPrompt('Busque por código KP o descripción')
                        ->getSearchResultsUsing(fn (string $search): array => $this->searchMaterials($search))
                        ->getOptionLabelUsing(fn (mixed $value): ?string => $this->materialOptionLabel($value)),
                    TextInput::make('quantity')
                        ->label('Cantidad física')
                        ->required()
                        ->extraInputAttributes([
                            'inputmode' => 'decimal',
                            'pattern' => '[0-9]+([.][0-9]{1,3})?',
                        ]),
                    Textarea::make('observations')
                        ->label('Observación del conteo')
                        ->rows(2),
                ])
                ->visible(fn (): bool => $this->isEditableState())
                ->action(fn (array $data): mixed => $this->addCountToDraft($data)),
            Action::make('submitForReview')
                ->label('Enviar a revisión')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->requiresConfirmation()
                ->modalHeading('Enviar levantamiento a revisión')
                ->modalDescription('Al enviar, la revisión actual y sus cantidades quedarán congeladas.')
                ->modalSubmitActionLabel('Enviar a revisión')
                ->visible(fn (): bool => $this->liftingStatus === InventoryLiftingStatus::Draft->value)
                ->action(fn (): mixed => $this->submitForReview()),
            Action::make('openCorrections')
                ->label('Iniciar correcciones')
                ->icon(Heroicon::OutlinedArrowPath)
                ->visible(fn (): bool => $this->liftingStatus === InventoryLiftingStatus::ChangesRequested->value)
                ->action(fn (): mixed => $this->openCorrections()),
        ];
    }

    public function createDraft(): void
    {
        $data = $this->form->getState();
        $lifting = $this->capture()->createDraft($this->currentUser(), (int) $this->getRecord()->getKey(), [
            'counted_at' => $data['counted_at'] ?? now()->toDateString(),
            'observations' => $data['observations'] ?? null,
            'lines' => [],
        ]);

        $this->fillFromLifting($lifting);
        Notification::make()->title('Borrador de inventario inicial creado')->success()->send();
    }

    public function saveDraft(): void
    {
        $data = $this->formPayload();
        $lifting = $this->capture()->saveDraft(
            $this->currentUser(),
            (int) $this->getRecord()->getKey(),
            $this->requiredLiftingId(),
            $this->revision,
            $this->draftVersion,
            $data,
        );

        $this->fillFromLifting($lifting);
        $this->notifyDraftSaved($data['lines'], $lifting, 'Borrador guardado');
    }

    public function submitForReview(): void
    {
        $data = $this->formPayload();
        $lifting = $this->capture()->submit(
            $this->currentUser(),
            (int) $this->getRecord()->getKey(),
            $this->requiredLiftingId(),
            $this->revision,
            $this->draftVersion,
            $data,
        );

        $this->fillFromLifting($lifting);
        $this->notifyDraftSaved($data['lines'], $lifting, 'Levantamiento enviado a revisión');
    }

    public function openCorrections(): void
    {
        $lifting = app(InventoryLiftingReview::class)->openCorrections(
            $this->currentUser(),
            (int) $this->getRecord()->getKey(),
            $this->requiredLiftingId(),
            $this->revision,
            $this->draftVersion,
        );

        $this->fillFromLifting($lifting);
        Notification::make()->title("Se abrió la revisión {$lifting->revision} para correcciones.")->success()->send();
    }

    public function beginEditingCount(int $index): void
    {
        $this->assertCurrentDraftIsEditable();
        $lines = array_values($this->data['lines'] ?? []);

        abort_unless(array_key_exists($index, $lines), 404);

        $this->editingLineIndex = $index;
        $this->editCountData = [
            'quantity' => (string) $lines[$index]['quantity'],
            'observations' => $lines[$index]['observations'] ?? null,
        ];
    }

    public function cancelEditingCount(): void
    {
        $this->editingLineIndex = null;
        $this->editCountData = ['quantity' => '', 'observations' => null];
    }

    public function saveEditedCount(): void
    {
        $this->assertCurrentDraftIsEditable();
        abort_if($this->editingLineIndex === null, 404);

        $submittedLines = array_values($this->data['lines'] ?? []);
        abort_unless(array_key_exists($this->editingLineIndex, $submittedLines), 404);

        $submittedLines[$this->editingLineIndex]['quantity'] = $this->editCountData['quantity'];
        $submittedLines[$this->editingLineIndex]['observations'] = $this->editCountData['observations'];
        $this->saveLines($submittedLines, 'Cantidad actualizada');
        $this->cancelEditingCount();
    }

    public function removeCount(int $index): void
    {
        $this->assertCurrentDraftIsEditable();
        $submittedLines = array_values($this->data['lines'] ?? []);
        abort_unless(array_key_exists($index, $submittedLines), 404);

        unset($submittedLines[$index]);
        $this->saveLines(array_values($submittedLines), 'Material eliminado del borrador');
        $this->cancelEditingCount();
    }

    /** @return array{service: MaintenanceService, lifting: ?InventoryLifting, returnEvent: ?InventoryLiftingEvent, materialsById: array<int, Material>} */
    protected function getViewData(): array
    {
        $state = $this->capture()->show($this->currentUser(), (int) $this->getRecord()->getKey());
        $lifting = $state['lifting'];
        $state['returnEvent'] = $lifting?->events->first(fn ($event): bool => $event->revision === $lifting->revision && $event->event === 'changes_requested');
        $materialIds = collect($this->data['lines'] ?? [])->pluck('material_id')->filter()->unique()->all();
        $state['materialsById'] = $materialIds === []
            ? []
            : Material::query()->with(['materialGroup', 'unit'])->whereKey($materialIds)->get()->keyBy(fn (Material $material): int => (int) $material->getKey())->all();

        return $state;
    }

    private function refreshFromDomain(): void
    {
        $state = $this->capture()->show($this->currentUser(), (int) $this->getRecord()->getKey());
        $lifting = $state['lifting'];

        if ($lifting === null) {
            $this->data = ['counted_at' => now()->toDateString(), 'observations' => null, 'lines' => []];

            return;
        }

        $this->fillFromLifting($lifting);
    }

    private function fillFromLifting(InventoryLifting $lifting): void
    {
        $this->liftingId = (int) $lifting->getKey();
        $this->revision = $lifting->revision;
        $this->draftVersion = $lifting->draft_version;
        $this->liftingStatus = $lifting->status->value;
        $this->data = [
            'counted_at' => $lifting->counted_at->toDateString(),
            'observations' => $lifting->observations,
            'lines' => $lifting->lines->where('revision', $lifting->revision)->map(fn ($line): array => [
                'material_id' => (string) $line->material_id,
                'quantity' => $line->quantity,
                'observations' => $line->observations,
            ])->values()->all(),
        ];

        $this->form->fill($this->data);
    }

    /** @return array<int|string, string> */
    private function searchMaterials(string $search): array
    {
        $search = trim($search);

        if (mb_strlen($search) < 2) {
            return [];
        }

        return Material::query()
            ->active()
            ->with(['materialGroup', 'unit'])
            ->with(['plantMaterials' => fn ($query) => $query->where('plant_id', $this->getRecord()->plant_id)])
            ->where(fn (Builder $query): Builder => $query
                ->where('code', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%"))
            ->orderBy('code')
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (Material $material): array => [$material->getKey() => $this->formatMaterialOption($material)])
            ->all();
    }

    private function materialOptionLabel(mixed $value): ?string
    {
        if (! is_numeric($value)) {
            return null;
        }

        $material = Material::query()
            ->with(['materialGroup', 'unit'])
            ->with(['plantMaterials' => fn ($query) => $query->where('plant_id', $this->getRecord()->plant_id)])
            ->find($value);

        return $material === null ? null : $this->formatMaterialOption($material);
    }

    private function formatMaterialOption(Material $material): string
    {
        $plantMaterial = $material->plantMaterials->first();
        $localStatus = match (true) {
            $plantMaterial?->is_enabled === true => 'Habilitado en Planta',
            $plantMaterial !== null => 'Deshabilitado en Planta',
            default => 'Sin habilitación local',
        };

        return implode(' — ', array_filter([
            $material->code,
            $material->name,
            $material->materialGroup->name,
            $material->type->getLabel(),
            $material->unit->name.' ('.$material->unit->symbol.')',
            $localStatus,
        ]));
    }

    /** @param array<int|string, array{material_id: int|string, quantity: string, observations: ?string}> $submittedLines */
    private function notifyDraftSaved(array $submittedLines, InventoryLifting $lifting, string $title): void
    {
        $duplicateGroups = collect($submittedLines)
            ->groupBy(fn (array $line): int => (int) $line['material_id'])
            ->filter(fn ($lines): bool => $lines->count() > 1);

        if ($duplicateGroups->isEmpty()) {
            Notification::make()->title($title)->success()->send();

            return;
        }

        $messages = $duplicateGroups->map(function ($lines, int $materialId) use ($lifting): string {
            $savedLine = $lifting->lines->first(fn ($line): bool => (int) $line->material_id === $materialId);

            return "Se consolidaron {$lines->count()} partidas del material {$savedLine->material->code}. Cantidad total: {$savedLine->quantity}.";
        });

        Notification::make()
            ->title('Partidas repetidas consolidadas')
            ->body(implode(' ', $messages->all()))
            ->success()
            ->send();
    }

    private function requiredLiftingId(): int
    {
        abort_if($this->liftingId === null, 404);

        return $this->liftingId;
    }

    private function currentUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    private function capture(): InventoryLiftingCapture
    {
        return app(InventoryLiftingCapture::class);
    }

    /** @param array<string, mixed> $count */
    private function addCountToDraft(array $count): void
    {
        abort_unless($this->isEditableState(), 403);

        if ($this->liftingId === null) {
            $this->createDraft();
        }

        $submittedLines = array_values($this->data['lines'] ?? []);
        $submittedLines[] = [
            'material_id' => $count['material_id'] ?? null,
            'quantity' => $count['quantity'] ?? null,
            'observations' => $count['observations'] ?? null,
        ];

        $this->saveLines($submittedLines, 'Conteo agregado');
    }

    /** @param array<int, array<string, mixed>> $submittedLines */
    private function saveLines(array $submittedLines, string $title): void
    {
        $data = $this->formPayload();
        $data['lines'] = $submittedLines;
        $lifting = $this->capture()->saveDraft(
            $this->currentUser(),
            (int) $this->getRecord()->getKey(),
            $this->requiredLiftingId(),
            $this->revision,
            $this->draftVersion,
            $data,
        );

        $this->fillFromLifting($lifting);
        $this->notifyDraftSaved($submittedLines, $lifting, $title);
    }

    /** @return array{counted_at: string, observations: ?string, lines: array<int, array<string, mixed>>} */
    private function formPayload(): array
    {
        $formData = $this->form->getState();

        return [
            'counted_at' => $formData['counted_at'] ?? now()->toDateString(),
            'observations' => $formData['observations'] ?? null,
            'lines' => array_values($this->data['lines'] ?? []),
        ];
    }

    private function isEditableState(): bool
    {
        return $this->liftingId === null || $this->liftingStatus === InventoryLiftingStatus::Draft->value;
    }

    private function assertCurrentDraftIsEditable(): void
    {
        abort_unless($this->liftingId !== null && $this->liftingStatus === InventoryLiftingStatus::Draft->value, 403);
        $lifting = $this->capture()->show($this->currentUser(), (int) $this->getRecord()->getKey())['lifting'];

        abort_unless($lifting?->getKey() === $this->liftingId && $lifting->status === InventoryLiftingStatus::Draft, 403);
    }
}
