<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Profil jam pelajaran (SPEC §6.1). */
enum ProfilJam: string implements HasLabel
{
    case Pagi = 'pagi';
    case Sore = 'sore';
    case Malam = 'malam';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pagi => 'Pagi',
            self::Sore => 'Sore',
            self::Malam => 'Malam',
        };
    }
}
