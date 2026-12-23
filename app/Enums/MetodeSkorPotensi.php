<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Empat metode skor mesin potensi (SPEK-ANALISIS-POTENSI §B5). */
enum MetodeSkorPotensi: string implements HasLabel
{
    case HitungYa = 'HITUNG_YA';
    case RerataLikert = 'RERATA_LIKERT';
    case JumlahBenar = 'JUMLAH_BENAR';
    case Eksternal = 'EKSTERNAL';

    public function getLabel(): string
    {
        return match ($this) {
            self::HitungYa => 'Hitung jawaban Ya',
            self::RerataLikert => 'Rerata skala Likert',
            self::JumlahBenar => 'Jumlah jawaban benar',
            self::Eksternal => 'Input hasil dari luar',
        };
    }
}
