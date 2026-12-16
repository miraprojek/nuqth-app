<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Penanda survei sebagai sumber indikator Rapor Pondok (SPEC §8.2). Skor survei = rata-rata pertanyaan skala 1–5. */
enum KategoriSurveiMutu: string implements HasLabel
{
    case RasaAman = 'rasa_aman';
    case KualitasPembelajaran = 'kualitas_pembelajaran';
    case Kebinekaan = 'kebinekaan';

    public function getLabel(): string
    {
        return match ($this) {
            self::RasaAman => 'Rasa aman',
            self::KualitasPembelajaran => 'Kualitas pembelajaran',
            self::Kebinekaan => 'Kebinekaan / akhlak sosial',
        };
    }
}
