<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Bahasa pengantar mapel (SPEC §6.1). */
enum BahasaPengantar: string implements HasLabel
{
    case Arab = 'arab';
    case Inggris = 'inggris';
    case Indonesia = 'indonesia';

    public function getLabel(): string
    {
        return match ($this) {
            self::Arab => 'Arab',
            self::Inggris => 'Inggris',
            self::Indonesia => 'Indonesia',
        };
    }
}
