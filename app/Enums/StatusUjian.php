<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum StatusUjian: string implements HasColor, HasIcon, HasLabel
{
    case Draft = 'draft';
    case Terbit = 'terbit';
    case Selesai = 'selesai';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Terbit => 'Terbit',
            self::Selesai => 'Selesai',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'info',
            self::Terbit => 'warning',
            self::Selesai => 'success',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Draft => Heroicon::OutlinedPencilSquare,
            self::Terbit => Heroicon::OutlinedPlayCircle,
            self::Selesai => Heroicon::OutlinedCheckCircle,
        };
    }
}
