<?php

namespace App\Filament\Supervisor\Resources\MaintenanceServices\Pages;

use App\Filament\Supervisor\Resources\MaintenanceServices\MaintenanceServiceResource;
use App\Models\MaintenanceService;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ViewMaintenanceService extends ViewRecord
{
    protected static string $resource = MaintenanceServiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            \App\Filament\Resources\MaintenanceServices\MaintenanceServiceResource::reviewPeriodInventoryAction(),
            \App\Filament\Resources\MaintenanceServices\MaintenanceServiceResource::submitPeriodAction(),
            Action::make('captureActivities')->label('Registrar actividad')
                ->visible(fn (MaintenanceService $record): bool => auth()->user()?->can('operate', [$record, 'maintenance.activity.create']) ?? false)
                ->url(fn (MaintenanceService $record): string => MaintenanceServiceResource::getActivitiesCaptureUrl($record)),
            Action::make('workProgram')->label('Programa de trabajo')
                ->url(fn (MaintenanceService $record): string => MaintenanceServiceResource::getUrl('view', ['record' => $record, 'relation' => 'programa'])),
            Action::make('activityHistory')->label('Mis registros')
                ->url(fn (MaintenanceService $record): string => MaintenanceServiceResource::getUrl('view', ['record' => $record, 'relation' => 'actividades'])),
            Action::make('inventoryLifting')->label('Inventario inicial')
                ->visible(fn (MaintenanceService $record): bool => auth()->user()?->hasRole('Supervisor', 'web')
                    && (auth()->user()?->can('maintenance.inventory.view') ?? false))
                ->url(fn (MaintenanceService $record): string => MaintenanceServiceResource::getUrl('inventory-lifting', ['record' => $record])),
        ];
    }
}
