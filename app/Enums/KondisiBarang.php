<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Kondisi inventaris/eksemplar buku. Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum KondisiBarang: string implements HasColor, HasIcon, HasLabel
{
    case Baik = 'baik';
    case RusakRingan = 'rusak_ringan';
    case RusakBerat = 'rusak_berat';
    case Hilang = 'hilang';

    public function getLabel(): string
    {
        return match ($this) {
            self::Baik => 'Baik',
            self::RusakRingan => 'Rusak ringan',
            self::RusakBerat => 'Rusak berat',
            self::Hilang => 'Hilang',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Baik => 'success',
            self::RusakRingan => 'warning',
            self::RusakBerat => 'danger',
            self::Hilang => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Baik => Heroicon::OutlinedCheckCircle,
            self::RusakRingan => Heroicon::OutlinedWrench,
            self::RusakBerat => Heroicon::OutlinedXCircle,
            self::Hilang => Heroicon::OutlinedQuestionMarkCircle,
        };
    }
}
