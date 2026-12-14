<?php

namespace App\Models;

use App\InventoryLiftingStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

#[Fillable(['inventory_lifting_id', 'revision', 'event', 'actor_id', 'comment'])]
class InventoryLiftingEvent extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::saving(function (self $event): void {
            if ($event->exists) {
                throw ValidationException::withMessages([
                    'inventory_lifting_event' => 'Los eventos del levantamiento son inmutables.',
                ]);
            }

            Validator::make($event->getAttributes(), [
                'inventory_lifting_id' => ['required', 'integer', 'exists:inventory_liftings,id'],
                'revision' => ['required', 'integer', 'min:1'],
                'event' => ['required', 'in:submitted,changes_requested,approved,revision_opened'],
                'actor_id' => ['required', 'integer', 'exists:users,id'],
                'comment' => ['nullable', 'string'],
            ])->validate();

            $lifting = $event->lifting()->firstOrFail();
            $eventIsValid = match ($event->event) {
                'submitted' => $lifting->status === InventoryLiftingStatus::Draft
                    && $lifting->revision === (int) $event->revision
                    && self::revisionHasSnapshots($lifting, (int) $event->revision),
                'changes_requested', 'approved' => $lifting->status === InventoryLiftingStatus::Submitted
                    && $lifting->revision === (int) $event->revision
                    && $lifting->events()->where('revision', $event->revision)->where('event', 'submitted')->exists(),
                'revision_opened' => $lifting->status === InventoryLiftingStatus::Draft
                    && $lifting->revision === (int) $event->revision
                    && (int) $event->revision > 1
                    && $lifting->events()->where('revision', (int) $event->revision - 1)->where('event', 'changes_requested')->exists()
                    && self::revisionHasSnapshots($lifting, (int) $event->revision),
                default => false,
            };

            if (! $eventIsValid) {
                throw ValidationException::withMessages([
                    'inventory_lifting_event' => 'El evento no corresponde al estado y revisión actuales del levantamiento.',
                ]);
            }

            if ($event->event === 'changes_requested' && trim((string) $event->comment) === '') {
                throw ValidationException::withMessages([
                    'comment' => 'El motivo de devolución es obligatorio.',
                ]);
            }
        });

        static::deleting(function (): void {
            throw ValidationException::withMessages([
                'inventory_lifting_event' => 'No se pueden eliminar eventos del levantamiento.',
            ]);
        });
    }

    public function lifting(): BelongsTo
    {
        return $this->belongsTo(InventoryLifting::class, 'inventory_lifting_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    private static function revisionHasSnapshots(InventoryLifting $lifting, int $revision): bool
    {
        return $lifting->lines()
            ->where('revision', $revision)
            ->whereNotNull('material_code_snapshot')
            ->whereNotNull('material_name_snapshot')
            ->whereNotNull('material_type_snapshot')
            ->whereNotNull('material_group_name_snapshot')
            ->whereNotNull('unit_name_snapshot')
            ->whereNotNull('unit_symbol_snapshot')
            ->exists();
    }

    protected function casts(): array
    {
        return ['revision' => 'integer', 'created_at' => 'datetime'];
    }
}
