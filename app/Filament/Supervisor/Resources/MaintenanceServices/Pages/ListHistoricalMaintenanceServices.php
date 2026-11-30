<?php

namespace App\Filament\Supervisor\Resources\MaintenanceServices\Pages;

use App\Filament\Supervisor\Resources\MaintenanceServices\MaintenanceServiceResource;
use Filament\Resources\Pages\ListRecords;

class ListHistoricalMaintenanceServices extends ListRecords
{
    protected static string $resource = MaintenanceServiceResource::class;

    protected static ?string $title = 'Historial de servicios';
}
