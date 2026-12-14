<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Mode laporan perundungan (Program Pondok Aman & Nyaman). Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum ModeLaporan: string implements HasColor, HasIcon, HasLabel
{
    case Anonim = 'anonim';
    case Rahasia = 'rahasia';
    case Biasa = 'biasa';

    public function getLabel(): string
    {
        return match ($this) {
            self::Anonim => 'Anonim (tanpa identitas)',
            self::Rahasia => 'Rahasia (identitas hanya untuk konselor & pimpinan)',
            self::Biasa => 'Dengan identitas',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Anonim => 'gray',
            self::Rahasia => 'gold',
            self::Biasa => 'info',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Anonim => Heroicon::OutlinedEyeSlash,
            self::Rahasia => Heroicon::OutlinedLockClosed,
            self::Biasa => Heroicon::OutlinedUser,
        };
    }
}
