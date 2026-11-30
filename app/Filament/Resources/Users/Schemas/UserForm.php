<?php

namespace App\Filament\Resources\Users\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Password;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->label('Nombre completo')->required()->maxLength(255),
                TextInput::make('email')->label('Correo electrónico')->email()->required()->maxLength(255)->unique(ignoreRecord: true),
                Select::make('role')->label('Rol')->required()->options([
                    'Administrador' => 'Administrador',
                    'Jefe de supervisores' => 'Jefe de supervisores',
                    'Supervisor' => 'Supervisor',
                ]),
                TextInput::make('password')->label('Contraseña inicial')->password()->revealable()
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->rules([Password::min(8)->mixedCase()->numbers()->symbols()])
                    ->validationMessages(['min' => 'La contraseña debe tener al menos 8 caracteres.'])
                    ->same('password_confirmation'),
                TextInput::make('password_confirmation')->label('Confirmar contraseña')->password()->revealable()
                    ->requiredWith('password')->dehydrated(false),
            ]);
    }
}
