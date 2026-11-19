<?php

namespace App\Filament\Resources\MaintenanceServices\Pages;

use App\Filament\Resources\MaintenanceServices\MaintenanceServiceResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Arr;

class EditMaintenanceService extends EditRecord
{
    protected static string $resource = MaintenanceServiceResource::class;

    protected static ?string $title = 'Editar Servicio';

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            MaintenanceServiceResource::workProgramAction(),
            ...MaintenanceServiceResource::statusActions(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return Arr::only($data, ['name', 'order_number', 'start_date', 'end_date', 'report_frequency', 'notes']);
    }
}
