<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum StatusPondok: string implements HasLabel
{
    case Swasta = 'swasta';
    case Negeri = 'negeri';

    public function getLabel(): string
    {
        return match ($this) {
            self::Swasta => 'Swasta',
            self::Negeri => 'Negeri',
        };
    }
}
