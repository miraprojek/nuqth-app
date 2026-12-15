<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Predikat sikap & karakter di rapor (SPEC §6.6). */
enum PredikatSikap: string implements HasLabel
{
    case SangatBaik = 'sangat_baik';
    case Baik = 'baik';
    case Cukup = 'cukup';
    case PerluBimbingan = 'perlu_bimbingan';

    public function getLabel(): string
    {
        return match ($this) {
            self::SangatBaik => 'Sangat baik',
            self::Baik => 'Baik',
            self::Cukup => 'Cukup',
            self::PerluBimbingan => 'Perlu bimbingan',
        };
    }

    public function labelArab(): string
    {
        return match ($this) {
            self::SangatBaik => 'ممتاز',
            self::Baik => 'جيد',
            self::Cukup => 'مقبول',
            self::PerluBimbingan => 'يحتاج إلى توجيه',
        };
    }
}
