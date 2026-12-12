<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'admin' => $this->hasRole(['Administrador', 'Jefe de supervisores'], $panel->getAuthGuard()),
            'supervisor' => $this->hasRole('Supervisor', $panel->getAuthGuard()),
            default => false,
        };
    }

    public function maintenanceServiceAssignments(): HasMany
    {
        return $this->hasMany(MaintenanceServiceSupervisor::class);
    }

    public function maintenanceFindings(): HasMany
    {
        return $this->hasMany(MaintenanceFinding::class, 'created_by');
    }

    public function inventoryMovementsPerformed(): HasMany
    {
        return $this->hasMany(InventoryMovement::class, 'performed_by');
    }

    public function inventoryLiftingsCreated(): HasMany
    {
        return $this->hasMany(InventoryLifting::class, 'created_by');
    }

    public function inventoryLiftingEventsActed(): HasMany
    {
        return $this->hasMany(InventoryLiftingEvent::class, 'actor_id');
    }

    public function maintenanceFindingEvidences(): HasMany
    {
        return $this->hasMany(MaintenanceFindingEvidence::class, 'uploaded_by');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
