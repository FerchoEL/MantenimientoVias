<?php

namespace App\Filament\Resources\MaintenanceServices\RelationManagers;

use App\Filament\Resources\MaintenanceServices\Pages\EditMaintenanceService;
use App\Filament\Resources\MaintenanceServices\Pages\ViewMaintenanceService;
use App\Models\MaintenanceService;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class SupervisorAssignmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'supervisorAssignments';

    protected static ?string $title = 'Supervisores asignados';

    protected static bool $isLazy = false;

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof MaintenanceService
            && in_array($pageClass, [EditMaintenanceService::class, ViewMaintenanceService::class], true)
            && (auth()->user()?->can('update', $ownerRecord) ?? false);
    }

    public function isReadOnly(): bool
    {
        return ! (auth()->user()?->can('update', $this->getOwnerRecord()) ?? false);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('user_id')->label('Supervisor')->required()->searchable()
                ->options(fn (): array => User::role('Supervisor', 'web')->orderBy('name')->get()
                    ->mapWithKeys(fn (User $user): array => [$user->id => $user->name.' — '.$user->email])->all()),
            DatePicker::make('start_date')->label('Vigente desde')->required(),
            DatePicker::make('end_date')->label('Vigente hasta')->afterOrEqual('start_date'),
            Toggle::make('active')->label('Asignación activa')->default(true),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('user_id')
            ->columns([
                TextColumn::make('supervisor.name')->label('Supervisor')->searchable(),
                TextColumn::make('supervisor.email')->label('Correo electrónico')->searchable(),
                TextColumn::make('start_date')->label('Desde')->date('d/m/Y'),
                TextColumn::make('end_date')->label('Hasta')->date('d/m/Y')->placeholder('Sin fecha final'),
                TextColumn::make('active')->label('Estado')->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Activa' : 'Finalizada')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->filters([
                //
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([]);
    }
}
