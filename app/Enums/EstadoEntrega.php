<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum EstadoEntrega: string implements HasColor, HasLabel
{
    case Pendiente = 'pendiente';
    case Parcial = 'parcial';
    case Devuelta = 'devuelta';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pendiente => 'En uso',
            self::Parcial => 'Devolvió parte',
            self::Devuelta => 'Devuelta',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pendiente => 'info',
            self::Parcial => 'warning',
            self::Devuelta => 'success',
        };
    }
}
