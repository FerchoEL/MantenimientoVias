<?php

namespace App\Filament\Resources\Materials\Tables;

use App\MaterialType;
use App\Models\Material;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class MaterialsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Código KP')->searchable()->sortable(),
                TextColumn::make('name')->label('Descripción')->searchable()->sortable(),
                TextColumn::make('materialGroup.name')->label('Grupo')->badge()->searchable()->sortable(),
                TextColumn::make('type')->label('Tipo')->badge()->sortable(),
                TextColumn::make('unit.name')->label('Unidad')->searchable()->sortable(),
                TextColumn::make('unit.symbol')->label('Símbolo')->searchable(),
                IconColumn::make('is_active')->label('Activo')->boolean(),
            ])
            ->filters([
                SelectFilter::make('material_group_id')->label('Grupo')->relationship('materialGroup', 'name'),
                SelectFilter::make('type')->label('Tipo')->options(MaterialType::class),
                SelectFilter::make('is_active')->label('Estado')->options([true => 'Activo', false => 'Inactivo']),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('toggleActive')
                    ->label(fn (Material $record): string => $record->is_active ? 'Desactivar' : 'Activar')
                    ->icon(fn (Material $record): Heroicon => $record->is_active ? Heroicon::OutlinedXCircle : Heroicon::OutlinedCheckCircle)
                    ->color(fn (Material $record): string => $record->is_active ? 'danger' : 'success')
                    ->authorize(fn (Material $record): bool => auth()->user()?->can('update', $record) ?? false)
                    ->requiresConfirmation()
                    ->action(function (Material $record): void {
                        $record->update(['is_active' => ! $record->is_active]);

                        Notification::make()
                            ->title($record->is_active ? 'Material activado' : 'Material desactivado')
                            ->success()
                            ->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([]),
            ]);
    }
}
