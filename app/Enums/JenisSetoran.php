<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Jenis setoran hafalan (SPEC §6.7 Tahfidz). Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum JenisSetoran: string implements HasColor, HasIcon, HasLabel
{
    case Ziyadah = 'ziyadah';
    case Murajaah = 'murajaah';
    case Tasmi = 'tasmi';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ziyadah => 'Ziyadah (hafalan baru)',
            self::Murajaah => 'Muraja\'ah (mengulang)',
            self::Tasmi => 'Tasmi\' (memperdengarkan)',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Ziyadah => 'primary',
            self::Murajaah => 'info',
            self::Tasmi => 'gold',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Ziyadah => Heroicon::OutlinedPlusCircle,
            self::Murajaah => Heroicon::OutlinedArrowPath,
            self::Tasmi => Heroicon::OutlinedSpeakerWave,
        };
    }
}
