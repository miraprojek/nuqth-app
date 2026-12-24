<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Status penugasan pengurus (Tahap 12G-1). Penugasan yang diganti atau dicabut tetap tersimpan sebagai riwayat. */
enum StatusPenugasan: string implements HasColor, HasIcon, HasLabel
{
    case Aktif = 'aktif';
    case Diganti = 'diganti';
    case Dicabut = 'dicabut';

    public function getLabel(): string
    {
        return match ($this) {
            self::Aktif => 'Aktif',
            self::Diganti => 'Diganti',
            self::Dicabut => 'Dicabut',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Aktif => 'success',
            self::Diganti => 'gray',
            self::Dicabut => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Aktif => Heroicon::OutlinedCheckCircle,
            self::Diganti => Heroicon::OutlinedArrowPath,
            self::Dicabut => Heroicon::OutlinedNoSymbol,
        };
    }
}
