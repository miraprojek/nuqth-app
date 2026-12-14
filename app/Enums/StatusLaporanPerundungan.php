<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Status penanganan laporan perundungan. Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum StatusLaporanPerundungan: string implements HasColor, HasIcon, HasLabel
{
    case Baru = 'baru';
    case Ditelaah = 'ditelaah';
    case Ditindaklanjuti = 'ditindaklanjuti';
    case Selesai = 'selesai';

    public function getLabel(): string
    {
        return match ($this) {
            self::Baru => 'Baru masuk',
            self::Ditelaah => 'Sedang ditelaah',
            self::Ditindaklanjuti => 'Ditindaklanjuti',
            self::Selesai => 'Selesai',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Baru => 'danger',
            self::Ditelaah => 'warning',
            self::Ditindaklanjuti => 'info',
            self::Selesai => 'success',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Baru => Heroicon::OutlinedBellAlert,
            self::Ditelaah => Heroicon::OutlinedMagnifyingGlass,
            self::Ditindaklanjuti => Heroicon::OutlinedArrowPath,
            self::Selesai => Heroicon::OutlinedCheckCircle,
        };
    }
}
