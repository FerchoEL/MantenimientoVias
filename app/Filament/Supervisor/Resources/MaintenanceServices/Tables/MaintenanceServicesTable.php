<?php

namespace App\Filament\Supervisor\Resources\MaintenanceServices\Tables;

use App\Filament\Supervisor\Resources\MaintenanceServices\MaintenanceServiceResource;
use App\Models\MaintenanceService;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class MaintenanceServicesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Servicio')->searchable()->wrap(),
                TextColumn::make('plant.client.name')->label('Cliente')->wrap(),
                TextColumn::make('plant.name')->label('Planta')->wrap(),
                TextColumn::make('start_date')->label('Inicio')->date('d/m/Y'),
                TextColumn::make('end_date')->label('Fin')->date('d/m/Y')->placeholder('Sin fecha final'),
                TextColumn::make('status')->label('Estado')->badge(),
            ])
            ->filters([])
            ->recordActions([
                Action::make('captureActivities')->label('Registrar actividad')
                    ->visible(fn (MaintenanceService $record): bool => auth()->user()?->can('operate', [$record, 'maintenance.activity.create']) ?? false)
                    ->url(fn (MaintenanceService $record): string => MaintenanceServiceResource::getUrl('view', ['record' => $record, 'relation' => 'actividades'])),
                Action::make('workProgram')->label('Consultar Programa')
                    ->url(fn (MaintenanceService $record): string => MaintenanceServiceResource::getUrl('view', ['record' => $record, 'relation' => 'programa'])),
                Action::make('activityHistory')->label('Ver registros')
                    ->url(fn (MaintenanceService $record): string => MaintenanceServiceResource::getUrl('view', ['record' => $record, 'relation' => 'actividades'])),
            ])
            ->toolbarActions([])
            ->recordUrl(fn (MaintenanceService $record): string => MaintenanceServiceResource::getUrl('view', ['record' => $record]));
    }
}
