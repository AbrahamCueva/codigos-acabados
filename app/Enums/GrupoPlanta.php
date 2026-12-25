<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum GrupoPlanta: string implements HasLabel
{
    case Japon = 'japon';
    case Regular = 'regular';

    public function getLabel(): string
    {
        return match ($this) {
            self::Japon => 'Japón',
            self::Regular => 'Regular',
        };
    }
}
