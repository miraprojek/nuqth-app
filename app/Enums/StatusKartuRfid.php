<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum StatusKartuRfid: string implements HasColor, HasLabel
{
    case Aktif = 'aktif';
    case Hilang = 'hilang';
    case Nonaktif = 'nonaktif';

    public function getLabel(): string
    {
        return match ($this) {
            self::Aktif => 'Aktif',
            self::Hilang => 'Hilang (diblokir)',
            self::Nonaktif => 'Nonaktif',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Aktif => 'success',
            self::Hilang => 'danger',
            self::Nonaktif => 'gray',
        };
    }
}
