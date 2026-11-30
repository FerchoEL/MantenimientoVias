<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['role'] = $this->record->getRoleNames()->first();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $role = Arr::pull($data, 'role');

        return DB::transaction(function () use ($record, $data, $role): Model {
            if ($record->hasRole('Administrador', 'web')
                && $role !== 'Administrador'
                && User::role('Administrador', 'web')->count() <= 1) {
                throw ValidationException::withMessages([
                    'role' => 'No se puede retirar el último Administrador del sistema.',
                ]);
            }

            $record->update($data);
            $record->syncRoles([$role]);

            return $record;
        });
    }
}
