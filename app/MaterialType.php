<?php

namespace App;

use Filament\Support\Contracts\HasLabel;

enum MaterialType: string implements HasLabel
{
    case Nuevo = 'N';
    case Recobro = 'R';

    public function getLabel(): string
    {
        return match ($this) {
            self::Nuevo => 'Nuevo (N)',
            self::Recobro => 'Recobro (R)',
        };
    }
}
