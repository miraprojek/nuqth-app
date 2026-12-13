<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Jenis mutasi santri (SPEC §6.1). */
enum JenisMutasi: string implements HasColor, HasLabel
{
    case Masuk = 'masuk';
    case Keluar = 'keluar';
    case PindahUnit = 'pindah_unit';

    public function getLabel(): string
    {
        return match ($this) {
            self::Masuk => 'Mutasi masuk',
            self::Keluar => 'Mutasi keluar',
            self::PindahUnit => 'Pindah unit',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Masuk => 'success',
            self::Keluar => 'danger',
            self::PindahUnit => 'info',
        };
    }
}
