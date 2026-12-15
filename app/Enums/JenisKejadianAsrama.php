<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Jenis catatan kejadian asrama. Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum JenisKejadianAsrama: string implements HasColor, HasIcon, HasLabel
{
    case Kesehatan = 'kesehatan';
    case Keamanan = 'keamanan';
    case Kerusakan = 'kerusakan';
    case Kebersihan = 'kebersihan';
    case Perilaku = 'perilaku';
    case Lainnya = 'lainnya';

    public function getLabel(): string
    {
        return match ($this) {
            self::Kesehatan => 'Kesehatan',
            self::Keamanan => 'Keamanan',
            self::Kerusakan => 'Kerusakan fasilitas',
            self::Kebersihan => 'Kebersihan',
            self::Perilaku => 'Perilaku',
            self::Lainnya => 'Lainnya',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Kesehatan => 'info',
            self::Keamanan => 'danger',
            self::Kerusakan => 'warning',
            self::Kebersihan => 'gray',
            self::Perilaku => 'warning',
            self::Lainnya => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Kesehatan => Heroicon::OutlinedHeart,
            self::Keamanan => Heroicon::OutlinedShieldExclamation,
            self::Kerusakan => Heroicon::OutlinedWrench,
            self::Kebersihan => Heroicon::OutlinedSparkles,
            self::Perilaku => Heroicon::OutlinedUserGroup,
            self::Lainnya => Heroicon::OutlinedEllipsisHorizontalCircle,
        };
    }
}
