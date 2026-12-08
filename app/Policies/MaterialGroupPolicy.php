<?php

namespace App\Policies;

use App\Models\MaterialGroup;
use App\Models\User;

class MaterialGroupPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole(['Administrador', 'Jefe de supervisores'], 'web')
            && $user->can('maintenance.material-group.view');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, MaterialGroup $materialGroup): bool
    {
        return $this->viewAny($user);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $this->canManage($user) && $user->can('maintenance.material-group.create');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, MaterialGroup $materialGroup): bool
    {
        return $this->canManage($user) && $user->can('maintenance.material-group.update');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, MaterialGroup $materialGroup): bool
    {
        return false;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, MaterialGroup $materialGroup): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, MaterialGroup $materialGroup): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    private function canManage(User $user): bool
    {
        return $user->hasRole('Administrador', 'web');
    }
}
