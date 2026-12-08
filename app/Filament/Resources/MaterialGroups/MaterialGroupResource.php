<?php

namespace App\Filament\Resources\MaterialGroups;

use App\Filament\Resources\MaterialGroups\Pages\CreateMaterialGroup;
use App\Filament\Resources\MaterialGroups\Pages\EditMaterialGroup;
use App\Filament\Resources\MaterialGroups\Pages\ListMaterialGroups;
use App\Filament\Resources\MaterialGroups\Schemas\MaterialGroupForm;
use App\Filament\Resources\MaterialGroups\Tables\MaterialGroupsTable;
use App\Models\MaterialGroup;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class MaterialGroupResource extends Resource
{
    protected static ?string $model = MaterialGroup::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = 'Inventario';

    protected static ?string $navigationLabel = 'Grupos de materiales';

    protected static ?string $modelLabel = 'grupo de material';

    protected static ?string $pluralModelLabel = 'grupos de materiales';

    public static function canViewAny(): bool
    {
        return Auth::user()?->can('viewAny', MaterialGroup::class) ?? false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withCount('materials')
            ->orderBy('name');
    }

    public static function form(Schema $schema): Schema
    {
        return MaterialGroupForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MaterialGroupsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMaterialGroups::route('/'),
            'create' => CreateMaterialGroup::route('/create'),
            'edit' => EditMaterialGroup::route('/{record}/edit'),
        ];
    }
}
