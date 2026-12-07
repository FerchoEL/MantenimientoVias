<?php

namespace App\Filament\Supervisor\Pages;

use App\Filament\Supervisor\Resources\MaintenanceServices\MaintenanceServiceResource;
use App\MaintenanceServiceStatus;
use App\Models\MaintenanceService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;

class SupervisorDashboard extends Page
{
    protected string $view = 'filament.supervisor.pages.supervisor-dashboard';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?string $navigationLabel = 'Mi jornada';

    protected static string|\UnitEnum|null $navigationGroup = 'Inicio';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole('Supervisor', 'web') ?? false;
    }

    /** @return array{services: Collection<int, MaintenanceService>} */
    public function getViewData(): array
    {
        return [
            'services' => MaintenanceService::query()
                ->visibleTo(auth()->user())
                ->where('status', MaintenanceServiceStatus::Active)
                ->whereHas('plant.client', fn ($query) => $query->where('active', true))
                ->with('plant.client')
                ->orderBy('name')
                ->get(),
        ];
    }

    public function serviceUrl(MaintenanceService $service, string $relation): string
    {
        return MaintenanceServiceResource::getUrl('view', ['record' => $service, 'relation' => $relation]);
    }

    public function captureUrl(MaintenanceService $service): string
    {
        return MaintenanceServiceResource::getActivitiesCaptureUrl($service);
    }
}
