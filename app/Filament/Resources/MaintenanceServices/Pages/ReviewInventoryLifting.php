<?php

namespace App\Filament\Resources\MaintenanceServices\Pages;

use App\Filament\Resources\MaintenanceServices\MaintenanceServiceResource;
use App\InventoryInitialMaterialization;
use App\InventoryLiftingReview;
use App\InventoryLiftingStatus;
use App\Models\InventoryLifting;
use App\Models\MaintenancePeriod;
use App\Models\MaintenanceService;
use App\Models\User;
use Brick\Math\BigDecimal;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Locked;

class ReviewInventoryLifting extends ViewRecord
{
    protected static string $resource = MaintenanceServiceResource::class;

    protected string $view = 'filament.resources.maintenance-services.pages.review-inventory-lifting';

    #[Locked]
    public ?int $reviewRevision = null;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $lifting = $this->review()->show($this->currentUser(), (int) $this->getRecord()->getKey())['lifting'];
        $this->reviewRevision = $lifting?->revision;
    }

    public function hydrate(): void
    {
        $this->review()->show($this->currentUser(), (int) $this->getRecord()->getKey());
    }

    public function getTitle(): string
    {
        return 'Inventario inicial';
    }

    public function getBreadcrumb(): string
    {
        return 'Inventario inicial';
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('requestChanges')
                ->label('Solicitar correcciones')
                ->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)
                ->color('warning')
                ->schema([
                    Textarea::make('reason')
                        ->label('Motivo de devolución')
                        ->required()
                        ->rows(4),
                ])
                ->visible(fn (): bool => $this->canDecideCurrentRevision(InventoryLiftingStatus::Submitted)
                    && $this->currentUser()->can(InventoryLiftingReview::REQUEST_CHANGES_PERMISSION))
                ->action(function (array $data): void {
                    $lifting = $this->review()->requestChanges(
                        $this->currentUser(),
                        $this->requiredLiftingId(),
                        $this->requiredRevision(),
                        (string) ($data['reason'] ?? ''),
                    );

                    $this->reviewRevision = $lifting->revision;
                    Notification::make()->title('Se solicitaron correcciones al levantamiento.')->success()->send();
                }),
            Action::make('approve')
                ->label('Aprobar inventario inicial')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Aprobar inventario inicial')
                ->modalDescription('La revisión quedará congelada. Esta acción no crea movimientos ni modifica saldos.')
                ->visible(fn (): bool => $this->canDecideCurrentRevision(InventoryLiftingStatus::Submitted)
                    && $this->currentUser()->can(InventoryLiftingReview::APPROVE_PERMISSION))
                ->action(function (): void {
                    $lifting = $this->review()->approve(
                        $this->currentUser(),
                        $this->requiredLiftingId(),
                        $this->requiredRevision(),
                    );

                    $this->reviewRevision = $lifting->revision;
                    Notification::make()->title('Inventario inicial aprobado.')->success()->send();
                }),
            Action::make('materialize')
                ->label('Aplicar inventario inicial')
                ->icon(Heroicon::OutlinedArchiveBoxArrowDown)
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading('Aplicar inventario inicial aprobado')
                ->modalDescription(fn (): string => $this->materializationStatus()['message'])
                ->visible(fn (): bool => $this->materializationStatus()['state'] === 'pending'
                    && $this->currentUser()->can(InventoryInitialMaterialization::PERMISSION))
                ->action(function (): void {
                    $result = app(InventoryInitialMaterialization::class)->materialize(
                        $this->currentUser(),
                        (int) $this->getRecord()->getKey(),
                    );

                    Notification::make()->title($result['message'])->success()->send();
                }),
        ];
    }

    /** @return array{service: MaintenanceService, lifting: ?InventoryLifting, previousRevision: ?int, comparisonLines: array<int, array<string, string>>, materialization: array<string, mixed>} */
    protected function getViewData(): array
    {
        $state = $this->review()->show($this->currentUser(), (int) $this->getRecord()->getKey());
        $lifting = $state['lifting'];
        $state['previousRevision'] = $lifting !== null && $lifting->revision > 1 ? $lifting->revision - 1 : null;
        $state['comparisonLines'] = $state['previousRevision'] === null
            ? []
            : $this->compareRevisions($lifting, $state['previousRevision']);
        $state['materialization'] = $lifting?->status === InventoryLiftingStatus::Approved
            ? $this->materializationStatus()
            : ['state' => 'unavailable', 'message' => 'El levantamiento debe estar aprobado antes de aplicarse.', 'period' => null, 'lines' => []];

        return $state;
    }

    /** @return array<int, array{code: string, name: string, previous: string, current: string, difference: string, change: string}> */
    private function compareRevisions(InventoryLifting $lifting, int $previousRevision): array
    {
        $currentLines = $lifting->lines->where('revision', $lifting->revision)->keyBy('material_id');
        $previousLines = $lifting->lines->where('revision', $previousRevision)->keyBy('material_id');

        return $previousLines->keys()->merge($currentLines->keys())->unique()->map(function ($materialId) use ($currentLines, $previousLines): array {
            $currentLine = $currentLines->get($materialId);
            $previousLine = $previousLines->get($materialId);
            $currentQuantity = BigDecimal::of($currentLine?->quantity ?? '0.000');
            $previousQuantity = BigDecimal::of($previousLine?->quantity ?? '0.000');
            $difference = $currentQuantity->minus($previousQuantity)->toScale(3)->__toString();

            return [
                'code' => (string) ($currentLine?->material_code_snapshot ?? $previousLine?->material_code_snapshot ?? '—'),
                'name' => (string) ($currentLine?->material_name_snapshot ?? $previousLine?->material_name_snapshot ?? 'Material'),
                'previous' => $previousQuantity->toScale(3)->__toString(),
                'current' => $currentQuantity->toScale(3)->__toString(),
                'difference' => $currentQuantity->compareTo($previousQuantity) > 0 ? '+'.$difference : $difference,
                'change' => $previousLine === null ? 'Agregado' : ($currentLine === null ? 'Retirado' : ($difference === '0.000' ? 'Sin cambio' : 'Modificado')),
            ];
        })->sortBy('code')->values()->all();
    }

    private function canDecideCurrentRevision(InventoryLiftingStatus $status): bool
    {
        $lifting = $this->review()->show($this->currentUser(), (int) $this->getRecord()->getKey())['lifting'];

        return $lifting !== null
            && $lifting->status === $status
            && $this->reviewRevision === $lifting->revision
            && (int) $lifting->created_by !== (int) $this->currentUser()->getKey();
    }

    private function requiredLiftingId(): int
    {
        $liftingId = $this->review()->show($this->currentUser(), (int) $this->getRecord()->getKey())['lifting']?->getKey();
        abort_if($liftingId === null, 404);

        return (int) $liftingId;
    }

    private function requiredRevision(): int
    {
        abort_if($this->reviewRevision === null, 404);

        return $this->reviewRevision;
    }

    private function currentUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    private function review(): InventoryLiftingReview
    {
        return app(InventoryLiftingReview::class);
    }

    /** @return array{state: string, message: string, period: ?MaintenancePeriod, lines: array<int, array<string, mixed>>} */
    private function materializationStatus(): array
    {
        return app(InventoryInitialMaterialization::class)->status(
            $this->currentUser(),
            (int) $this->getRecord()->getKey(),
        );
    }
}
