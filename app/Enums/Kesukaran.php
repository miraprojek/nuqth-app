<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Kesukaran mapel untuk penyusun jadwal ujian tulis (Tahap 12C-2). Kosong dianggap Sedang. */
enum Kesukaran: string implements HasLabel
{
    case Ringan = 'ringan';
    case Sedang = 'sedang';
    case Berat = 'berat';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ringan => 'Ringan',
            self::Sedang => 'Sedang',
            self::Berat => 'Berat',
        };
    }

    public function bobot(): int
    {
        return match ($this) {
            self::Ringan => 1,
            self::Sedang => 2,
            self::Berat => 3,
        };
    }
}
