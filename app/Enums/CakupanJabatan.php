<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Lingkup jabatan pengurus di pondok putra, putri, atau keduanya (Tahap 12G-1). */
enum CakupanJabatan: string implements HasLabel
{
    case Umum = 'umum';
    case Ikhwan = 'ikhwan';
    case Akhwat = 'akhwat';

    public function getLabel(): string
    {
        return match ($this) {
            self::Umum => 'Umum',
            self::Ikhwan => 'Ikhwan',
            self::Akhwat => 'Akhwat',
        };
    }
}
