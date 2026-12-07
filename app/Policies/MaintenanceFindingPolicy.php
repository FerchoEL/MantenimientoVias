<?php

namespace App\Policies;

use App\Models\MaintenanceFinding;
use App\Models\MaintenanceService;
use App\Models\User;

class MaintenanceFindingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('maintenance.finding.view');
    }

    public function view(User $user, MaintenanceFinding $finding): bool
    {
        return $user->can('maintenance.finding.view') && $user->can('view', $finding->service);
    }

    public function create(User $user, MaintenanceService $service): bool
    {
        return $user->can('operate', [$service, 'maintenance.finding.create']);
    }

    public function update(User $user, MaintenanceFinding $finding): bool
    {
        return false;
    }

    public function delete(User $user, MaintenanceFinding $finding): bool
    {
        return false;
    }
}
