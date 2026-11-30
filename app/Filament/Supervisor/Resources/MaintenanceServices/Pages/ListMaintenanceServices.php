<?php

namespace App\Filament\Supervisor\Resources\MaintenanceServices\Pages;

use App\Filament\Supervisor\Resources\MaintenanceServices\MaintenanceServiceResource;
use App\MaintenanceServiceStatus;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListMaintenanceServices extends ListRecords
{
    protected static string $resource = MaintenanceServiceResource::class;

    protected function getTableQuery(): Builder
    {
        return parent::getTableQuery()
            ->where('status', MaintenanceServiceStatus::Active)
            ->whereHas('plant.client', fn (Builder $query): Builder => $query->where('active', true));
    }
}
