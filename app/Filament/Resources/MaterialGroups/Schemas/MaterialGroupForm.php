<?php

namespace App\Filament\Resources\MaterialGroups\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class MaterialGroupForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nombre')
                    ->required()
                    ->maxLength(100)
                    ->unique(ignoreRecord: true)
                    ->dehydrateStateUsing(fn (?string $state): string => trim($state ?? ''))
                    ->validationMessages([
                        'required' => 'El nombre del grupo es obligatorio.',
                        'unique' => 'Ya existe un grupo de material con ese nombre.',
                    ]),
                Toggle::make('is_active')->label('Activo globalmente')->default(true),
            ]);
    }
}
