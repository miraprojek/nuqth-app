<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Kategori kasus BK. Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum KategoriKasus: string implements HasColor, HasIcon, HasLabel
{
    case Disiplin = 'disiplin';
    case Akademik = 'akademik';
    case Sosial = 'sosial';
    case Keluarga = 'keluarga';
    case Perundungan = 'perundungan';
    case KesehatanMental = 'kesehatan_mental';
    case Lainnya = 'lainnya';

    public function getLabel(): string
    {
        return match ($this) {
            self::Disiplin => 'Disiplin',
            self::Akademik => 'Akademik',
            self::Sosial => 'Sosial / pertemanan',
            self::Keluarga => 'Keluarga',
            self::Perundungan => 'Perundungan',
            self::KesehatanMental => 'Kesehatan mental',
            self::Lainnya => 'Lainnya',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Disiplin => 'warning',
            self::Akademik => 'info',
            self::Sosial => 'info',
            self::Keluarga => 'info',
            self::Perundungan => 'danger',
            self::KesehatanMental => 'danger',
            self::Lainnya => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Disiplin => Heroicon::OutlinedScale,
            self::Akademik => Heroicon::OutlinedAcademicCap,
            self::Sosial => Heroicon::OutlinedUserGroup,
            self::Keluarga => Heroicon::OutlinedHome,
            self::Perundungan => Heroicon::OutlinedShieldExclamation,
            self::KesehatanMental => Heroicon::OutlinedHeart,
            self::Lainnya => Heroicon::OutlinedEllipsisHorizontalCircle,
        };
    }
}
