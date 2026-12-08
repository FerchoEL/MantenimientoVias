<?php

namespace App\Filament\Resources\MaterialGroups\Tables;

use App\Models\MaterialGroup;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class MaterialGroupsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nombre')->searchable()->sortable(),
                TextColumn::make('materials_count')->label('Materiales')->sortable(),
                IconColumn::make('is_active')->label('Activo')->boolean(),
            ])
            ->filters([
                SelectFilter::make('is_active')->label('Estado')->options([true => 'Activo', false => 'Inactivo']),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('toggleActive')
                    ->label(fn (MaterialGroup $record): string => $record->is_active ? 'Desactivar' : 'Activar')
                    ->icon(fn (MaterialGroup $record): Heroicon => $record->is_active ? Heroicon::OutlinedXCircle : Heroicon::OutlinedCheckCircle)
                    ->color(fn (MaterialGroup $record): string => $record->is_active ? 'danger' : 'success')
                    ->authorize(fn (MaterialGroup $record): bool => auth()->user()?->can('update', $record) ?? false)
                    ->requiresConfirmation()
                    ->action(function (MaterialGroup $record): void {
                        $record->update(['is_active' => ! $record->is_active]);

                        Notification::make()
                            ->title($record->is_active ? 'Grupo de material activado' : 'Grupo de material desactivado')
                            ->success()
                            ->send();
                    }),
            ])
            ->toolbarActions([]);
    }
}
