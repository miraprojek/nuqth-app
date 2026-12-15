<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Bobot pelanggaran/kejadian. Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum TingkatPelanggaran: string implements HasColor, HasIcon, HasLabel
{
    case Ringan = 'ringan';
    case Sedang = 'sedang';
    case Berat = 'berat';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ringan => 'Ringan',
            self::Sedang => 'Sedang',
            self::Berat => 'Berat',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Ringan => 'info',
            self::Sedang => 'warning',
            self::Berat => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Ringan => Heroicon::OutlinedInformationCircle,
            self::Sedang => Heroicon::OutlinedExclamationTriangle,
            self::Berat => Heroicon::OutlinedExclamationCircle,
        };
    }
}
