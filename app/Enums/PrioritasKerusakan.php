<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Prioritas laporan kerusakan sarpras. Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum PrioritasKerusakan: string implements HasColor, HasIcon, HasLabel
{
    case Rendah = 'rendah';
    case Sedang = 'sedang';
    case Tinggi = 'tinggi';
    case Darurat = 'darurat';

    public function getLabel(): string
    {
        return match ($this) {
            self::Rendah => 'Rendah',
            self::Sedang => 'Sedang',
            self::Tinggi => 'Tinggi',
            self::Darurat => 'Darurat (membahayakan)',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Rendah => 'gray',
            self::Sedang => 'info',
            self::Tinggi => 'warning',
            self::Darurat => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Rendah => Heroicon::OutlinedArrowDown,
            self::Sedang => Heroicon::OutlinedMinus,
            self::Tinggi => Heroicon::OutlinedArrowUp,
            self::Darurat => Heroicon::OutlinedExclamationTriangle,
        };
    }
}
