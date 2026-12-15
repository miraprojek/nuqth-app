<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Jenis tagihan santri (SPEC §6.11). */
enum KategoriTagihan: string implements HasLabel
{
    case Spp = 'spp';
    case Makan = 'makan';
    case Asrama = 'asrama';
    case DaftarUlang = 'daftar_ulang';
    case Kitab = 'kitab';
    case Seragam = 'seragam';
    case Kegiatan = 'kegiatan';
    case Lainnya = 'lainnya';

    public function getLabel(): string
    {
        return match ($this) {
            self::Spp => 'SPP / syahriah',
            self::Makan => 'Uang makan',
            self::Asrama => 'Asrama',
            self::DaftarUlang => 'Daftar ulang',
            self::Kitab => 'Kitab',
            self::Seragam => 'Seragam',
            self::Kegiatan => 'Kegiatan',
            self::Lainnya => 'Lainnya',
        };
    }
}
