<?php

namespace App\Policies;

use App\Models\MaintenanceActivity;
use App\Models\MaintenanceService;
use App\Models\User;

class MaintenanceActivityPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('maintenance.activity.view');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, MaintenanceActivity $maintenanceActivity): bool
    {
        return $user->can('view', $maintenanceActivity->service);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user, MaintenanceService $service): bool
    {
        return $user->can('operate', [$service, 'maintenance.activity.create']);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, MaintenanceActivity $maintenanceActivity): bool
    {
        return false;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, MaintenanceActivity $maintenanceActivity): bool
    {
        return false;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, MaintenanceActivity $maintenanceActivity): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, MaintenanceActivity $maintenanceActivity): bool
    {
        return false;
    }
}
