<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Status santri (SPEC §7.2). */
enum StatusSantri: string implements HasColor, HasLabel
{
    case Aktif = 'aktif';
    case Cuti = 'cuti';
    case MutasiKeluar = 'mutasi_keluar';
    case Lulus = 'lulus';
    case Keluar = 'keluar';

    public function getLabel(): string
    {
        return match ($this) {
            self::Aktif => 'Aktif',
            self::Cuti => 'Cuti',
            self::MutasiKeluar => 'Mutasi keluar',
            self::Lulus => 'Lulus',
            self::Keluar => 'Keluar',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Aktif => 'success',
            self::Cuti => 'warning',
            self::MutasiKeluar => 'gray',
            self::Lulus => 'info',
            self::Keluar => 'danger',
        };
    }
}
