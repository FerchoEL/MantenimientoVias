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
                'event' => ['required', 'in:submitted'],
                'actor_id' => ['required', 'integer', 'exists:users,id'],
                'comment' => ['nullable', 'string'],
            ])->validate();

            $lifting = $event->lifting()->firstOrFail();
            $hasSnapshotLines = $lifting->lines()
                ->where('revision', $event->revision)
                ->whereNotNull('material_code_snapshot')
                ->whereNotNull('material_name_snapshot')
                ->whereNotNull('material_type_snapshot')
                ->whereNotNull('material_group_name_snapshot')
                ->whereNotNull('unit_name_snapshot')
                ->whereNotNull('unit_symbol_snapshot')
                ->exists();

            if ($lifting->status !== InventoryLiftingStatus::Draft
                || $lifting->revision !== (int) $event->revision
                || ! $hasSnapshotLines) {
                throw ValidationException::withMessages([
                    'inventory_lifting_event' => 'Sólo se puede registrar el envío de una revisión borrador congelada.',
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

    protected function casts(): array
    {
        return ['revision' => 'integer', 'created_at' => 'datetime'];
    }
}
