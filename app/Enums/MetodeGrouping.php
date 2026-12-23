<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Cara membagi kelompok belajar (SPEK-ANALISIS-POTENSI §A8). */
enum MetodeGrouping: string implements HasLabel
{
    case Heterogen = 'HETEROGEN';
    case Homogen = 'HOMOGEN';

    public function getLabel(): string
    {
        return match ($this) {
            self::Heterogen => 'Heterogen (kelompok kerja seimbang)',
            self::Homogen => 'Homogen (minat sejenis)',
        };
    }
}
