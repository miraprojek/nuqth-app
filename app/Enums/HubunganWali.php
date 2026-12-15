<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Hubungan wali dengan santri (SPEC §7.2). */
enum HubunganWali: string implements HasLabel
{
    case Ayah = 'ayah';
    case Ibu = 'ibu';
    case Wali = 'wali';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ayah => 'Ayah',
            self::Ibu => 'Ibu',
            self::Wali => 'Wali',
        };
    }
}
