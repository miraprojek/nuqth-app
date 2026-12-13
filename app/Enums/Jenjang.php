<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Jenjang unit pendidikan (SPEC §7.1). */
enum Jenjang: string implements HasLabel
{
    case Diniyah = 'diniyah';
    case Tmi = 'tmi';
    case Smp = 'smp';
    case Mts = 'mts';
    case Sma = 'sma';
    case Ma = 'ma';
    case Smk = 'smk';

    public function getLabel(): string
    {
        return match ($this) {
            self::Diniyah => 'Diniyah',
            self::Tmi => 'TMI/KMI',
            self::Smp => 'SMP',
            self::Mts => 'MTs',
            self::Sma => 'SMA',
            self::Ma => 'MA',
            self::Smk => 'SMK',
        };
    }
}
