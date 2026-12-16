<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Status program Rencana Kerja Tahunan (SPEC §6.9). Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum StatusRkt: string implements HasColor, HasIcon, HasLabel
{
    case Rencana = 'rencana';
    case Berjalan = 'berjalan';
    case Selesai = 'selesai';
    case Tertunda = 'tertunda';
    case Batal = 'batal';

    public function getLabel(): string
    {
        return match ($this) {
            self::Rencana => 'Rencana',
            self::Berjalan => 'Berjalan',
            self::Selesai => 'Selesai',
            self::Tertunda => 'Tertunda',
            self::Batal => 'Batal',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Rencana => 'gray',
            self::Berjalan => 'info',
            self::Selesai => 'success',
            self::Tertunda => 'warning',
            self::Batal => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Rencana => Heroicon::OutlinedPencilSquare,
            self::Berjalan => Heroicon::OutlinedArrowPath,
            self::Selesai => Heroicon::OutlinedCheckCircle,
            self::Tertunda => Heroicon::OutlinedPauseCircle,
            self::Batal => Heroicon::OutlinedNoSymbol,
        };
    }
}
