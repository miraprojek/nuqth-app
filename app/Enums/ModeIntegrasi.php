<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Cara satu mapel menumpang ke mapel lain (Tahap 12B, D-139). */
enum ModeIntegrasi: string implements HasLabel
{
    /** Tanpa jadwal & nilai sendiri, mis. Dictation → Reading & Grammar. */
    case Terintegrasi = 'terintegrasi';

    /** Mapel pondok yang nilainya diambil dari mapel umum di rombel formal, mis. Bahasa Inggris. */
    case NilaiRujukan = 'nilai_rujukan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Terintegrasi => 'Terintegrasi (tanpa jadwal & nilai sendiri)',
            self::NilaiRujukan => 'Nilai mengikuti mapel formal',
        };
    }
}
