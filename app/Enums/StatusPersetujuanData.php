<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum StatusPersetujuanData: string implements HasColor, HasIcon, HasLabel
{
    case Diberikan = 'diberikan';
    case Dicabut = 'dicabut';

    public function getLabel(): string
    {
        return match ($this) {
            self::Diberikan => 'Diberikan',
            self::Dicabut => 'Dicabut',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Diberikan => 'success',
            self::Dicabut => 'danger',
        };
    }

    /** Ikon pendamping warna (SPEC §15A.3 butir 3). */
    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Diberikan => Heroicon::OutlinedShieldCheck,
            self::Dicabut => Heroicon::OutlinedShieldExclamation,
        };
    }
}
