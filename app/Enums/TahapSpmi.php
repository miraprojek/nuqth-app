<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Tahap siklus SPMI: penetapan → pelaksanaan → evaluasi → pengendalian → peningkatan (SPEC §6.9). Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum TahapSpmi: string implements HasColor, HasIcon, HasLabel
{
    case Penetapan = 'penetapan';
    case Pelaksanaan = 'pelaksanaan';
    case Evaluasi = 'evaluasi';
    case Pengendalian = 'pengendalian';
    case Peningkatan = 'peningkatan';
    case Selesai = 'selesai';

    public function getLabel(): string
    {
        return match ($this) {
            self::Penetapan => '1. Penetapan standar',
            self::Pelaksanaan => '2. Pelaksanaan',
            self::Evaluasi => '3. Evaluasi',
            self::Pengendalian => '4. Pengendalian',
            self::Peningkatan => '5. Peningkatan',
            self::Selesai => 'Siklus selesai',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Penetapan => 'info',
            self::Pelaksanaan => 'info',
            self::Evaluasi => 'warning',
            self::Pengendalian => 'warning',
            self::Peningkatan => 'success',
            self::Selesai => 'success',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Penetapan => Heroicon::OutlinedFlag,
            self::Pelaksanaan => Heroicon::OutlinedPlay,
            self::Evaluasi => Heroicon::OutlinedMagnifyingGlass,
            self::Pengendalian => Heroicon::OutlinedAdjustmentsHorizontal,
            self::Peningkatan => Heroicon::OutlinedArrowTrendingUp,
            self::Selesai => Heroicon::OutlinedCheckCircle,
        };
    }

    /** Tahap sesudahnya; null bila siklus sudah selesai. */
    public function berikutnya(): ?self
    {
        return match ($this) {
            self::Penetapan => self::Pelaksanaan,
            self::Pelaksanaan => self::Evaluasi,
            self::Evaluasi => self::Pengendalian,
            self::Pengendalian => self::Peningkatan,
            self::Peningkatan => self::Selesai,
            self::Selesai => null,
        };
    }
}
