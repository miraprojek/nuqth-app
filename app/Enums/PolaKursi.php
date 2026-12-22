<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Pola Smart Seating (Tahap 12C-2). */
enum PolaKursi: string implements HasLabel
{
    case Absen = 'absen';
    case Acak = 'acak';
    case SilangTingkat = 'silang_tingkat';
    case SilangKelas = 'silang_kelas';

    public function getLabel(): string
    {
        return match ($this) {
            self::Absen => 'Urut absen',
            self::Acak => 'Acak',
            self::SilangTingkat => 'Silang tingkat',
            self::SilangKelas => 'Silang rombel',
        };
    }
}
