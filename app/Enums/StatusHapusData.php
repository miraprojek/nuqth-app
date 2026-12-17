<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Status permintaan hapus data dari halaman publik /hapus-data (SPEC §11, §14). */
enum StatusHapusData: string implements HasColor, HasIcon, HasLabel
{
    case Baru = 'baru';
    case Diproses = 'diproses';
    case Selesai = 'selesai';
    case Ditolak = 'ditolak';

    public function getLabel(): string
    {
        return match ($this) {
            self::Baru => 'Baru',
            self::Diproses => 'Diproses',
            self::Selesai => 'Selesai',
            self::Ditolak => 'Ditolak',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Baru => 'warning',
            self::Diproses => 'info',
            self::Selesai => 'success',
            self::Ditolak => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Baru => Heroicon::OutlinedInboxArrowDown,
            self::Diproses => Heroicon::OutlinedArrowPath,
            self::Selesai => Heroicon::OutlinedCheckCircle,
            self::Ditolak => Heroicon::OutlinedNoSymbol,
        };
    }
}
