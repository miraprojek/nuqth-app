<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Status masa khidmat pengurus (Tahap 12G-1): satu masa aktif per unit atau pondok. */
enum StatusMasaKhidmat: string implements HasColor, HasIcon, HasLabel
{
    case Rencana = 'rencana';
    case Aktif = 'aktif';
    case Selesai = 'selesai';

    public function getLabel(): string
    {
        return match ($this) {
            self::Rencana => 'Rencana',
            self::Aktif => 'Aktif',
            self::Selesai => 'Selesai',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Rencana => 'warning',
            self::Aktif => 'success',
            self::Selesai => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Rencana => Heroicon::OutlinedCalendar,
            self::Aktif => Heroicon::OutlinedCheckCircle,
            self::Selesai => Heroicon::OutlinedArchiveBox,
        };
    }
}
