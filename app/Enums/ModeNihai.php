<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Cara nilai Ujian Niha'i masuk ke Transkrip Pondok (D-186). */
enum ModeNihai: string implements HasLabel
{
    case Kolom = 'kolom';
    case SemesterAkhir = 'semester_akhir';

    public function getLabel(): string
    {
        return match ($this) {
            self::Kolom => 'Kolom terpisah, digabung dengan rata-rata rapor',
            self::SemesterAkhir => 'Mengisi nilai semester akhir (6 / 6 Int Sem II)',
        };
    }
}
