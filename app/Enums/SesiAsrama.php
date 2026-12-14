<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Sesi presensi asrama (SPEC §6.7 Asrama). Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum SesiAsrama: string implements HasColor, HasIcon, HasLabel
{
    case Malam = 'malam';
    case Subuh = 'subuh';

    public function getLabel(): string
    {
        return match ($this) {
            self::Malam => 'Malam',
            self::Subuh => 'Subuh',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Malam => 'primary',
            self::Subuh => 'info',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Malam => Heroicon::OutlinedMoon,
            self::Subuh => Heroicon::OutlinedSun,
        };
    }
}
