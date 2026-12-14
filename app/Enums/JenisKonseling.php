<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Jenis sesi konseling. Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum JenisKonseling: string implements HasColor, HasIcon, HasLabel
{
    case Individu = 'individu';
    case Kelompok = 'kelompok';

    public function getLabel(): string
    {
        return match ($this) {
            self::Individu => 'Individu',
            self::Kelompok => 'Kelompok',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Individu => 'primary',
            self::Kelompok => 'info',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Individu => Heroicon::OutlinedUser,
            self::Kelompok => Heroicon::OutlinedUserGroup,
        };
    }
}
