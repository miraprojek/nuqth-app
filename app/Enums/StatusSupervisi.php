<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Status supervisi akademik (SPEC §6.8). Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum StatusSupervisi: string implements HasColor, HasIcon, HasLabel
{
    case Terjadwal = 'terjadwal';
    case Selesai = 'selesai';
    case Batal = 'batal';

    public function getLabel(): string
    {
        return match ($this) {
            self::Terjadwal => 'Terjadwal',
            self::Selesai => 'Selesai',
            self::Batal => 'Batal',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Terjadwal => 'info',
            self::Selesai => 'success',
            self::Batal => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Terjadwal => Heroicon::OutlinedCalendarDays,
            self::Selesai => Heroicon::OutlinedCheckCircle,
            self::Batal => Heroicon::OutlinedNoSymbol,
        };
    }
}
