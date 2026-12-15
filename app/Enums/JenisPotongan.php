<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Potongan tagihan: diskon (pengurang pendapatan) atau beasiswa/subsidi (beban). */
enum JenisPotongan: string implements HasLabel
{
    case Diskon = 'diskon';
    case Beasiswa = 'beasiswa';
    case Subsidi = 'subsidi';

    public function getLabel(): string
    {
        return match ($this) {
            self::Diskon => 'Diskon',
            self::Beasiswa => 'Beasiswa',
            self::Subsidi => 'Subsidi',
        };
    }
}
