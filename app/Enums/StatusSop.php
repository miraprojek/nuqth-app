<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Status dokumen SOP (SPEC §6.9). Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum StatusSop: string implements HasColor, HasIcon, HasLabel
{
    case Draf = 'draf';
    case Berlaku = 'berlaku';
    case Dicabut = 'dicabut';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draf => 'Draf',
            self::Berlaku => 'Berlaku',
            self::Dicabut => 'Dicabut',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draf => 'gray',
            self::Berlaku => 'success',
            self::Dicabut => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Draf => Heroicon::OutlinedPencilSquare,
            self::Berlaku => Heroicon::OutlinedDocumentCheck,
            self::Dicabut => Heroicon::OutlinedNoSymbol,
        };
    }
}
