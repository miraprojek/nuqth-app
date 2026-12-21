<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Keadaan jadwal CBT: DRAFT tersimpan, selebihnya dihitung dari sesi pertama s.d. terakhir. Tidak disimpan di basis data. */
enum KeadaanJadwal: string implements HasColor, HasIcon, HasLabel
{
    case Draft = 'draft';
    case Mendatang = 'mendatang';
    case Berlangsung = 'berlangsung';
    case Selesai = 'selesai';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Mendatang => 'Mendatang',
            self::Berlangsung => 'Berlangsung',
            self::Selesai => 'Selesai',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Mendatang => 'info',
            self::Berlangsung => 'warning',
            self::Selesai => 'success',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Draft => Heroicon::OutlinedPencilSquare,
            self::Mendatang => Heroicon::OutlinedClock,
            self::Berlangsung => Heroicon::OutlinedPlayCircle,
            self::Selesai => Heroicon::OutlinedCheckCircle,
        };
    }
}
