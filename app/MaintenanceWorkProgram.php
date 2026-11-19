<?php

namespace App;

use App\Models\MaintenanceService;
use App\Models\MaintenanceWorkProgramItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class MaintenanceWorkProgram
{
    /** @param array<string, mixed> $data */
    public function save(User $actor, int $serviceId, array $data, ?int $itemId = null): MaintenanceWorkProgramItem
    {
        return DB::transaction(function () use ($actor, $serviceId, $data, $itemId): MaintenanceWorkProgramItem {
            $service = MaintenanceService::query()->lockForUpdate()->findOrFail($serviceId);
            $item = $itemId === null ? new MaintenanceWorkProgramItem : $service->workProgramItems()->lockForUpdate()->findOrFail($itemId);
            $gate = Gate::forUser(User::query()->findOrFail($actor->id));
            $service->plant()->sharedLock()->firstOrFail()->client()->sharedLock()->firstOrFail();
            if ($item->exists) {
                $gate->authorize('update', $item);
            } else {
                $gate->authorize('create', [MaintenanceWorkProgramItem::class, $service]);
            }
            $item->fill(collect($data)->only($item->getFillable())->all());
            if (! $item->exists) {
                $item->maintenance_service_id = $service->id;
                $item->created_by = $actor->id;
            }
            $item->updated_by = $actor->id;
            $item->save();

            return $item;
        });
    }
}
