<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Profil terpadu hanya boleh dicetak dan dibagikan setelah disetujui BK (§B7 butir 7). */
enum StatusProfilPotensi: string implements HasLabel
{
    case Draf = 'DRAF';
    case DisetujuiBk = 'DISETUJUI_BK';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draf => 'Draf',
            self::DisetujuiBk => 'Disetujui BK',
        };
    }
}
