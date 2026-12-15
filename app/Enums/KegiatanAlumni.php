<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Kegiatan alumni saat ini (tracer study). Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum KegiatanAlumni: string implements HasColor, HasIcon, HasLabel
{
    case Kuliah = 'kuliah';
    case Bekerja = 'bekerja';
    case Wirausaha = 'wirausaha';
    case Mengabdi = 'mengabdi';
    case Lainnya = 'lainnya';

    public function getLabel(): string
    {
        return match ($this) {
            self::Kuliah => 'Kuliah',
            self::Bekerja => 'Bekerja',
            self::Wirausaha => 'Wirausaha',
            self::Mengabdi => 'Mengabdi di pondok/masyarakat',
            self::Lainnya => 'Lainnya',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Kuliah => 'info',
            self::Bekerja => 'primary',
            self::Wirausaha => 'success',
            self::Mengabdi => 'gold',
            self::Lainnya => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Kuliah => Heroicon::OutlinedAcademicCap,
            self::Bekerja => Heroicon::OutlinedBriefcase,
            self::Wirausaha => Heroicon::OutlinedBuildingStorefront,
            self::Mengabdi => Heroicon::OutlinedHeart,
            self::Lainnya => Heroicon::OutlinedEllipsisHorizontalCircle,
        };
    }
}
