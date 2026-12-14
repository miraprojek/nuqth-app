<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Siapa yang mengisi jurnal kebiasaan. Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum SumberKebiasaan: string implements HasColor, HasIcon, HasLabel
{
    case Santri = 'santri';
    case Wali = 'wali';
    case Musyrif = 'musyrif';
    case WaliKelas = 'wali_kelas';
    case Staf = 'staf';

    public function getLabel(): string
    {
        return match ($this) {
            self::Santri => istilah('santri').' sendiri',
            self::Wali => istilah('wali'),
            self::Musyrif => 'Musyrif asrama',
            self::WaliKelas => 'Wali kelas',
            self::Staf => 'Staf kesiswaan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Santri => 'primary',
            self::Wali => 'info',
            self::Musyrif => 'primary',
            self::WaliKelas => 'primary',
            self::Staf => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Santri => Heroicon::OutlinedUser,
            self::Wali => Heroicon::OutlinedHome,
            self::Musyrif => Heroicon::OutlinedMoon,
            self::WaliKelas => Heroicon::OutlinedAcademicCap,
            self::Staf => Heroicon::OutlinedBriefcase,
        };
    }
}
