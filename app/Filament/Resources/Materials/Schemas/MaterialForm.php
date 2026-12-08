<?php

namespace App\Filament\Resources\Materials\Schemas;

use App\MaterialType;
use App\Models\MaintenanceUnit;
use App\Models\Material;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class MaterialForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')
                    ->label('Código KP')
                    ->required()
                    ->maxLength(30)
                    ->unique(ignoreRecord: true)
                    ->dehydrateStateUsing(fn (?string $state): string => Str::upper(trim($state ?? '')))
                    ->disabled(fn (?Material $record): bool => $record !== null)
                    ->validationMessages([
                        'required' => 'El código KP es obligatorio.',
                        'unique' => 'Ya existe un material con ese código KP.',
                    ]),
                TextInput::make('name')
                    ->label('Descripción')
                    ->required()
                    ->maxLength(160)
                    ->validationMessages([
                        'required' => 'La descripción del material es obligatoria.',
                    ]),
                Select::make('material_group_id')
                    ->label('Grupo')
                    ->relationship('materialGroup', 'name', function (Builder $query, Select $component): Builder {
                        $query->where('is_active', true);
                        $record = $component->getRecord();
                        if ($record instanceof Material && $record->material_group_id !== null) {
                            $query->orWhereKey($record->material_group_id);
                        }

                        return $query;
                    })
                    ->searchable()
                    ->preload()
                    ->required(),
                Select::make('type')
                    ->label('Tipo')
                    ->options(MaterialType::class)
                    ->required(),
                Select::make('unit_id')
                    ->label('Unidad de inventario')
                    ->relationship('unit', 'name', function (Builder $query, Select $component): Builder {
                        $query->where('active', true);
                        $record = $component->getRecord();
                        if ($record instanceof Material && $record->unit_id !== null) {
                            $query->orWhereKey($record->unit_id);
                        }

                        return $query;
                    })
                    ->getOptionLabelFromRecordUsing(fn (MaintenanceUnit $unit): string => "{$unit->name} ({$unit->symbol})")
                    ->default(fn (): ?int => MaintenanceUnit::query()
                        ->where('active', true)
                        ->whereRaw('LOWER(name) = ?', ['pieza'])
                        ->whereRaw('LOWER(symbol) = ?', ['pza'])
                        ->value('id'))
                    ->searchable()
                    ->preload()
                    ->required()
                    ->validationMessages([
                        'required' => 'La unidad de inventario es obligatoria.',
                    ]),
                Toggle::make('is_active')->label('Activo globalmente')->default(true),
            ]);
    }
}
