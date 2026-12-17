<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Status berita website publik (SPEC §6.16). */
enum StatusBerita: string implements HasColor, HasIcon, HasLabel
{
    case Draf = 'draf';
    case Terbit = 'terbit';

    public function getLabel(): string
    {
        return $this === self::Draf ? 'Draf' : 'Terbit';
    }

    public function getColor(): string
    {
        return $this === self::Draf ? 'gray' : 'success';
    }

    public function getIcon(): Heroicon
    {
        return $this === self::Draf ? Heroicon::OutlinedPencilSquare : Heroicon::OutlinedGlobeAlt;
    }
}
