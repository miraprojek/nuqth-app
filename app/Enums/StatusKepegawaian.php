<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Status kepegawaian (SPEC §7.2). */
enum StatusKepegawaian: string implements HasLabel
{
    case Tetap = 'tetap';
    case TidakTetap = 'tidak_tetap';
    case Honorer = 'honorer';
    case Pns = 'pns';

    public function getLabel(): string
    {
        return match ($this) {
            self::Tetap => 'Pegawai tetap yayasan',
            self::TidakTetap => 'Pegawai tidak tetap',
            self::Honorer => 'Honorer',
            self::Pns => 'PNS/ASN',
        };
    }
}
