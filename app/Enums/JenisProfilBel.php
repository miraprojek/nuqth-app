<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Profil bel digital. Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum JenisProfilBel: string implements HasColor, HasIcon, HasLabel
{
    case Reguler = 'reguler';
    case Ramadhan = 'ramadhan';
    case Ujian = 'ujian';

    public function getLabel(): string
    {
        return match ($this) {
            self::Reguler => 'Reguler',
            self::Ramadhan => 'Ramadhan',
            self::Ujian => 'Ujian',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Reguler => 'primary',
            self::Ramadhan => 'gold',
            self::Ujian => 'info',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Reguler => Heroicon::OutlinedClock,
            self::Ramadhan => Heroicon::OutlinedMoon,
            self::Ujian => Heroicon::OutlinedPencilSquare,
        };
    }
}
