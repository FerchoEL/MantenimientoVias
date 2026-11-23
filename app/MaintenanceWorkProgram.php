<?php

namespace App;

use App\Models\MaintenanceService;
use App\Models\MaintenanceWorkProgram as WorkProgram;
use App\Models\MaintenanceWorkProgramEvent;
use App\Models\MaintenanceWorkProgramItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class MaintenanceWorkProgram
{
    /** @param array<string, mixed> $data */
    public function save(User $actor, int $serviceId, array $data, ?int $itemId = null): MaintenanceWorkProgramItem
    {
        return DB::transaction(function () use ($actor, $serviceId, $data, $itemId): MaintenanceWorkProgramItem {
            [$service, $program, $gate] = $this->lockedContext($actor, $serviceId);
            $item = $itemId === null ? new MaintenanceWorkProgramItem : $service->workProgramItems()->lockForUpdate()->findOrFail($itemId);
            $gate->authorize($item->exists ? 'update' : 'create', $item->exists ? $item : [MaintenanceWorkProgramItem::class, $service]);
            $this->assertWritable($program);
            $before = $item->exists ? $item->planningSnapshot() : null;
            $formal = ! $item->exists || $this->isFormalChange($item, $data);
            $item->fill(collect($data)->only($item->getFillable())->all());
            if ($item->exists && ! $item->isDirty()) {
                return $item;
            }
            $reason = $this->reason($data['reprogramming_reason'] ?? null, $program->status === MaintenanceWorkProgramStatus::Active && $formal);
            if (! $item->exists) {
                $item->maintenance_service_id = $service->id;
                $item->created_by = $actor->id;
            }
            $item->updated_by = $actor->id;
            $item->save();
            $this->recordChange($program, $item, $before, $actor, $reason, $formal ? 'item_reprogrammed' : 'administrative_update', $formal);

            return $item;
        });
    }

    public function activate(User $actor, int $serviceId): WorkProgram
    {
        return DB::transaction(function () use ($actor, $serviceId): WorkProgram {
            [$service, $program, $gate] = $this->lockedContext($actor, $serviceId);
            $gate->authorize('create', [MaintenanceWorkProgramItem::class, $service]);
            if ($program->status !== MaintenanceWorkProgramStatus::Draft) {
                throw ValidationException::withMessages(['program' => 'Solo se puede activar un programa en Borrador.']);
            }
            $items = $service->workProgramItems()->lockForUpdate()->where('status', 'planned')->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['program' => 'Agregue al menos una partida vigente antes de activar el programa.']);
            }
            foreach ($items as $item) {
                $item->assertReadyForActivation();
            }
            $program->fill(['status' => MaintenanceWorkProgramStatus::Active, 'revision' => 1, 'activated_by' => $actor->id, 'activated_at' => now()])->save();
            $this->event($program, null, 'activated', 1, null, ['items' => $items->map(fn (MaintenanceWorkProgramItem $item): array => $item->planningSnapshot())->all()], null, $actor);

            return $program;
        });
    }

    public function complete(User $actor, int $serviceId): WorkProgram
    {
        return DB::transaction(function () use ($actor, $serviceId): WorkProgram {
            [$service, $program, $gate] = $this->lockedContext($actor, $serviceId);
            $gate->authorize('create', [MaintenanceWorkProgramItem::class, $service]);
            if ($program->status !== MaintenanceWorkProgramStatus::Active) {
                throw ValidationException::withMessages(['program' => 'Solo se puede completar un programa Activo.']);
            }
            $program->fill(['status' => MaintenanceWorkProgramStatus::Completed, 'completed_by' => $actor->id, 'completed_at' => now()])->save();
            $this->event($program, null, 'completed', null, null, ['status' => 'completed'], null, $actor);

            return $program;
        });
    }

    public function cancel(User $actor, int $serviceId, int $itemId, ?string $reason = null): MaintenanceWorkProgramItem
    {
        return DB::transaction(function () use ($actor, $serviceId, $itemId, $reason): MaintenanceWorkProgramItem {
            [$service, $program, $gate] = $this->lockedContext($actor, $serviceId);
            $item = $service->workProgramItems()->lockForUpdate()->findOrFail($itemId);
            $gate->authorize('update', $item);
            $this->assertWritable($program);
            if ($item->status === 'cancelled') {
                throw ValidationException::withMessages(['item' => 'La partida ya está cancelada.']);
            }
            $reason = $this->reason($reason, $program->status === MaintenanceWorkProgramStatus::Active);
            $before = $item->planningSnapshot();
            $item->status = 'cancelled';
            $item->cancelled_by = $actor->id;
            $item->cancelled_at = now();
            $item->cancellation_reason = $reason;
            $item->updated_by = $actor->id;
            $item->save();
            $this->recordChange($program, $item, $before, $actor, $reason, 'item_cancelled', true);

            return $item;
        });
    }

    /** @return array{MaintenanceService, WorkProgram, \Illuminate\Contracts\Auth\Access\Gate} */
    private function lockedContext(User $actor, int $serviceId): array
    {
        $service = MaintenanceService::query()->lockForUpdate()->findOrFail($serviceId);
        $service->plant()->sharedLock()->firstOrFail()->client()->sharedLock()->firstOrFail();
        $program = WorkProgram::query()->where('maintenance_service_id', $service->id)->lockForUpdate()->first();
        if (! $program) {
            $program = WorkProgram::create(['maintenance_service_id' => $service->id]);
            $program = WorkProgram::query()->whereKey($program->id)->lockForUpdate()->firstOrFail();
        }

        return [$service, $program, Gate::forUser(User::query()->findOrFail($actor->id))];
    }

    /** @param array<string, mixed> $data */
    private function isFormalChange(MaintenanceWorkProgramItem $item, array $data): bool
    {
        return collect(['maintenance_activity_concept_id', 'maintenance_activity_suboption_id', 'maintenance_unit_id', 'quantity', 'track_id', 'track_section_id', 'track_switch_id'])->contains(fn (string $field): bool => array_key_exists($field, $data) && ! $this->samePlanningValue($field, $item->getRawOriginal($field), $data[$field]));
    }

    private function samePlanningValue(string $field, mixed $current, mixed $submitted): bool
    {
        if ($field === 'quantity') {
            return number_format((float) $current, 2, '.', '') === number_format((float) $submitted, 2, '.', '');
        }

        return (string) ($current ?? '') === (string) ($submitted ?? '');
    }

    private function assertWritable(WorkProgram $program): void
    {
        if ($program->status === MaintenanceWorkProgramStatus::Completed) {
            throw ValidationException::withMessages(['program' => 'El programa Completado solo se puede consultar.']);
        }
    }

    private function reason(mixed $reason, bool $required): ?string
    {
        $reason = is_string($reason) ? trim($reason) : null;
        if ($required && blank($reason)) {
            throw ValidationException::withMessages(['reprogramming_reason' => 'El motivo de reprogramación es obligatorio para un programa Activo.']);
        }
        if (filled($reason) && mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['reprogramming_reason' => 'El motivo no puede superar 1000 caracteres.']);
        }

        return $reason;
    }

    /** @param array<string, mixed>|null $before */
    private function recordChange(WorkProgram $program, MaintenanceWorkProgramItem $item, ?array $before, User $actor, ?string $reason, string $operation, bool $formal): void
    {
        $revision = null;
        if ($program->status === MaintenanceWorkProgramStatus::Active && $formal) {
            $program->increment('revision');
            $program->refresh();
            $revision = $program->revision;
        }
        $this->event($program, $item, $operation, $revision, $before, $item->planningSnapshot(), $reason, $actor);
    }

    /** @param array<string, mixed>|null $before @param array<string, mixed>|null $after */
    private function event(WorkProgram $program, ?MaintenanceWorkProgramItem $item, string $operation, ?int $revision, ?array $before, ?array $after, ?string $reason, User $actor): void
    {
        MaintenanceWorkProgramEvent::create(['maintenance_work_program_id' => $program->id, 'maintenance_work_program_item_id' => $item?->id, 'operation' => $operation, 'revision' => $revision, 'before_values' => $before, 'after_values' => $after, 'reason' => $reason, 'created_by' => $actor->id]);
    }
}
