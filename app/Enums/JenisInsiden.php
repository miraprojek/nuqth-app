<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Jenis insiden ujian (Tahap 12C-2). */
enum JenisInsiden: string implements HasLabel
{
    case Kecurangan = 'kecurangan';
    case Kesehatan = 'kesehatan';
    case Naskah = 'naskah';
    case Teknis = 'teknis';
    case Ketertiban = 'ketertiban';
    case Lain = 'lain';

    public function getLabel(): string
    {
        return match ($this) {
            self::Kecurangan => 'Kecurangan',
            self::Kesehatan => 'Kesehatan',
            self::Naskah => 'Naskah / LJK',
            self::Teknis => 'Teknis & sarana',
            self::Ketertiban => 'Ketertiban',
            self::Lain => 'Lainnya',
        };
    }
}
