<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum StatusDokumenVerifikasi: string implements HasColor, HasIcon, HasLabel
{
    case Sah = 'sah';
    case Diganti = 'diganti';
    case Dicabut = 'dicabut';

    public function getLabel(): string
    {
        return match ($this) {
            self::Sah => 'Sah & terdaftar',
            self::Diganti => 'Diganti versi baru',
            self::Dicabut => 'Dicabut',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Sah => 'success',
            self::Diganti => 'warning',
            self::Dicabut => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Sah => Heroicon::OutlinedCheckBadge,
            self::Diganti => Heroicon::OutlinedArrowPath,
            self::Dicabut => Heroicon::OutlinedNoSymbol,
        };
    }
}
