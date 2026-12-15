<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Sifat surat masuk. Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum SifatSurat: string implements HasColor, HasIcon, HasLabel
{
    case Biasa = 'biasa';
    case Penting = 'penting';
    case Segera = 'segera';
    case Rahasia = 'rahasia';

    public function getLabel(): string
    {
        return match ($this) {
            self::Biasa => 'Biasa',
            self::Penting => 'Penting',
            self::Segera => 'Segera',
            self::Rahasia => 'Rahasia',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Biasa => 'gray',
            self::Penting => 'warning',
            self::Segera => 'danger',
            self::Rahasia => 'gold',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Biasa => Heroicon::OutlinedEnvelope,
            self::Penting => Heroicon::OutlinedExclamationCircle,
            self::Segera => Heroicon::OutlinedBolt,
            self::Rahasia => Heroicon::OutlinedLockClosed,
        };
    }
}
