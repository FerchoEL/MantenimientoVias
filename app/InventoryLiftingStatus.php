<?php

namespace App;

use Filament\Support\Contracts\HasLabel;

enum InventoryLiftingStatus: string implements HasLabel
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case ChangesRequested = 'changes_requested';
    case Approved = 'approved';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Submitted => 'En revisión',
            self::ChangesRequested => 'Cambios solicitados',
            self::Approved => 'Aprobado',
        };
    }
}
