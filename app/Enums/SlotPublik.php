<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * Penempatan foto Galeri Pondok di Portal Publik (D-117): hero (3 slide sinematik + rel thumbnail),
 * unggulan (grid 8 kartu program/fasilitas), umum (hanya halaman Galeri).
 */
enum SlotPublik: string implements HasColor, HasIcon, HasLabel
{
    case Hero = 'hero';
    case Unggulan = 'unggulan';
    case Umum = 'umum';

    /** Jumlah maksimum yang ditampilkan beranda per slot. */
    public function batas(): ?int
    {
        return match ($this) {
            self::Hero => 3,
            self::Unggulan => 8,
            self::Umum => null,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Hero => 'Hero beranda',
            self::Unggulan => 'Kartu unggulan',
            self::Umum => 'Galeri umum',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Hero => 'success',
            self::Unggulan => 'info',
            self::Umum => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Hero => Heroicon::OutlinedSparkles,
            self::Unggulan => Heroicon::OutlinedSquares2x2,
            self::Umum => Heroicon::OutlinedPhoto,
        };
    }
}
