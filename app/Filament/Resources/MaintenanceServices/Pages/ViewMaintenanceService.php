<?php

namespace App\Filament\Resources\MaintenanceServices\Pages;

use App\Filament\Resources\MaintenanceServices\MaintenanceServiceResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewMaintenanceService extends ViewRecord
{
    protected static string $resource = MaintenanceServiceResource::class;

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            MaintenanceServiceResource::activitiesCaptureAction(),
            MaintenanceServiceResource::workProgramAction(),
            MaintenanceServiceResource::workProgramSamplePdfAction(),
            MaintenanceServiceResource::workProgramHistoryPdfAction(),
            MaintenanceServiceResource::inventoryLiftingReviewAction(),
            MaintenanceServiceResource::openPeriodAction(),
            MaintenanceServiceResource::reviewPeriodInventoryAction(),
            MaintenanceServiceResource::submitPeriodAction(),
            EditAction::make(),
        ];
    }
}
