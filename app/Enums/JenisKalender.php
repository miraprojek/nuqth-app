<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Jenis agenda kalender akademik (SPEC §6.1, §7.1). */
enum JenisKalender: string implements HasColor, HasLabel
{
    case Libur = 'libur';
    case Ujian = 'ujian';
    case Kegiatan = 'kegiatan';
    case EfektifKhusus = 'efektif_khusus';

    public function getLabel(): string
    {
        return match ($this) {
            self::Libur => 'Libur',
            self::Ujian => 'Ujian',
            self::Kegiatan => 'Kegiatan',
            self::EfektifKhusus => 'Hari efektif khusus',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Libur => 'danger',
            self::Ujian => 'warning',
            self::Kegiatan => 'info',
            self::EfektifKhusus => 'success',
        };
    }
}
