<?php

namespace App;

use Filament\Support\Contracts\HasLabel;

enum MaintenanceWorkProgramStatus: string implements HasLabel
{
    case Draft = 'draft';
    case Active = 'active';
    case Completed = 'completed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Active => 'Activo',
            self::Completed => 'Completado',
        };
    }
}
