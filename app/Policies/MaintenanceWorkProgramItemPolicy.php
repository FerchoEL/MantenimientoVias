<?php

namespace App\Policies;

use App\MaintenanceServiceStatus;
use App\Models\MaintenanceService;
use App\Models\MaintenanceWorkProgramItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class MaintenanceWorkProgramItemPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('viewAny', MaintenanceService::class) && $user->can('maintenance.program.view');
    }

    public function viewProgram(User $user, MaintenanceService $service): bool
    {
        return $this->viewAny($user) && $user->can('view', $service);
    }

    public function view(User $user, MaintenanceWorkProgramItem $item): bool
    {
        return $this->viewProgram($user, $item->service);
    }

    public function create(User $user, MaintenanceService $service): bool
    {
        return $user->hasRole(['Administrador', 'Jefe de supervisores'], 'web')
            && $user->can('maintenance.program.manage')
            && $this->viewProgram($user, $service)
            && MaintenanceService::query()->whereKey($service->getKey())
                ->whereIn('status', [MaintenanceServiceStatus::Planned, MaintenanceServiceStatus::Active])
                ->whereHas('plant.client', fn (Builder $client): Builder => $client->where('active', true))
                ->exists();
    }

    public function update(User $user, MaintenanceWorkProgramItem $item): bool
    {
        return $this->create($user, $item->service);
    }

    public function delete(User $user, MaintenanceWorkProgramItem $item): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
