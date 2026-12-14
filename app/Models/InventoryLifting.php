<?php

namespace App\Models;

use App\InventoryLiftingStatus;
use Database\Factories\InventoryLiftingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

#[Fillable(['maintenance_service_id', 'created_by', 'counted_at', 'observations'])]
class InventoryLifting extends Model
{
    /** @use HasFactory<InventoryLiftingFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => 'draft',
        'revision' => 1,
        'draft_version' => 1,
    ];

    protected static function booted(): void
    {
        static::saving(function (self $lifting): void {
            Validator::make($lifting->getAttributes(), [
                'maintenance_service_id' => ['required', 'integer', 'exists:maintenance_services,id'],
                'created_by' => ['required', 'integer', 'exists:users,id'],
                'status' => ['required', Rule::enum(InventoryLiftingStatus::class)],
                'counted_at' => ['required', 'date'],
                'revision' => ['required', 'integer', 'min:1'],
                'draft_version' => ['required', 'integer', 'min:1'],
                'observations' => ['nullable', 'string'],
            ])->validate();

            if (! $lifting->exists) {
                if ($lifting->status !== InventoryLiftingStatus::Draft || (int) $lifting->revision !== 1) {
                    throw ValidationException::withMessages([
                        'inventory_lifting' => 'El levantamiento inicial debe comenzar como borrador de la revisión 1.',
                    ]);
                }

                return;
            }

            $persistedStatus = InventoryLiftingStatus::from($lifting->getRawOriginal('status'));
            $persistedRevision = (int) $lifting->getRawOriginal('revision');

            if ($persistedStatus === InventoryLiftingStatus::Draft) {
                if ($lifting->isDirty('revision') || ($lifting->isDirty('status') && $lifting->status !== InventoryLiftingStatus::Submitted)) {
                    throw ValidationException::withMessages([
                        'status' => 'La única transición disponible para el borrador es enviarlo a revisión.',
                    ]);
                }
            } elseif ($persistedStatus === InventoryLiftingStatus::Submitted) {
                if ($lifting->isDirty('revision') || ($lifting->isDirty('status') && ! in_array($lifting->status, [InventoryLiftingStatus::ChangesRequested, InventoryLiftingStatus::Approved], true))) {
                    throw ValidationException::withMessages([
                        'status' => 'La revisión enviada sólo puede devolverse o aprobarse mediante el flujo autorizado.',
                    ]);
                }

                if (array_diff(array_keys($lifting->getDirty()), ['status']) !== []) {
                    throw ValidationException::withMessages([
                        'inventory_lifting' => 'Un levantamiento enviado no se puede modificar.',
                    ]);
                }

                if ($lifting->isDirty('status')) {
                    $requiredEvent = $lifting->status === InventoryLiftingStatus::ChangesRequested
                        ? 'changes_requested'
                        : 'approved';

                    if (! $lifting->events()->where('revision', $persistedRevision)->where('event', $requiredEvent)->exists()) {
                        throw ValidationException::withMessages([
                            'status' => 'La transición requiere su evento auditable correspondiente.',
                        ]);
                    }
                }
            } elseif ($persistedStatus === InventoryLiftingStatus::ChangesRequested) {
                $isOpeningRevision = $lifting->status === InventoryLiftingStatus::Draft
                    && $lifting->isDirty('revision')
                    && (int) $lifting->revision === $persistedRevision + 1
                    && $lifting->isDirty('draft_version')
                    && (int) $lifting->draft_version > (int) $lifting->getRawOriginal('draft_version')
                    && array_diff(array_keys($lifting->getDirty()), ['status', 'revision', 'draft_version']) === [];

                if (! $isOpeningRevision || ! $lifting->events()->where('revision', $persistedRevision)->where('event', 'changes_requested')->exists()) {
                    throw ValidationException::withMessages([
                        'status' => 'Sólo puede abrirse una nueva revisión después de una devolución registrada.',
                    ]);
                }
            } else {
                throw ValidationException::withMessages([
                    'inventory_lifting' => 'Un levantamiento aprobado es inmutable.',
                ]);
            }

            if ($lifting->status === InventoryLiftingStatus::Submitted) {
                $hasFrozenLines = $lifting->lines()
                    ->where('revision', $lifting->revision)
                    ->whereNotNull('material_code_snapshot')
                    ->whereNotNull('material_name_snapshot')
                    ->whereNotNull('material_type_snapshot')
                    ->whereNotNull('material_group_name_snapshot')
                    ->whereNotNull('unit_name_snapshot')
                    ->whereNotNull('unit_symbol_snapshot')
                    ->exists();

                $hasSubmittedEvent = $lifting->events()
                    ->where('revision', $lifting->revision)
                    ->where('event', 'submitted')
                    ->exists();

                if (! $hasFrozenLines || ! $hasSubmittedEvent) {
                    throw ValidationException::withMessages([
                        'status' => 'Antes de enviar, guarde líneas con snapshot y registre el evento de envío.',
                    ]);
                }
            }
        });

        static::deleting(function (): void {
            throw ValidationException::withMessages([
                'inventory_lifting' => 'No se pueden eliminar levantamientos; se debe conservar su histórico.',
            ]);
        });
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(MaintenanceService::class, 'maintenance_service_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InventoryLiftingLine::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(InventoryLiftingEvent::class);
    }

    protected function casts(): array
    {
        return [
            'status' => InventoryLiftingStatus::class,
            'counted_at' => 'date',
            'revision' => 'integer',
            'draft_version' => 'integer',
        ];
    }
}
