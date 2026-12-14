<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum StatusTugas: string implements HasColor, HasLabel
{
    case Terbit = 'terbit';
    case Ditutup = 'ditutup';

    public function getLabel(): string
    {
        return match ($this) {
            self::Terbit => 'Terbuka',
            self::Ditutup => 'Ditutup',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Terbit => 'info',
            self::Ditutup => 'gray',
        };
    }
}
