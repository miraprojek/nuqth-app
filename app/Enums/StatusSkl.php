<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum StatusSkl: string implements HasColor, HasIcon, HasLabel
{
    case Terbit = 'terbit';
    case Dicabut = 'dicabut';

    public function getLabel(): string
    {
        return match ($this) {
            self::Terbit => 'Berlaku',
            self::Dicabut => 'Dicabut',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Terbit => 'success',
            self::Dicabut => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Terbit => Heroicon::OutlinedCheckBadge,
            self::Dicabut => Heroicon::OutlinedNoSymbol,
        };
    }
}
