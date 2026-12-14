<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum StatusPersetujuanData: string implements HasColor, HasLabel
{
    case Diberikan = 'diberikan';
    case Dicabut = 'dicabut';

    public function getLabel(): string
    {
        return match ($this) {
            self::Diberikan => 'Diberikan',
            self::Dicabut => 'Dicabut',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Diberikan => 'success',
            self::Dicabut => 'danger',
        };
    }
}
