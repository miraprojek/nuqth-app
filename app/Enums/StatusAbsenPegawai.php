<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Status kehadiran ustadz/tendik (SPEC §6.4 Absensi Pegawai). */
enum StatusAbsenPegawai: string implements HasColor, HasLabel
{
    case Hadir = 'hadir';
    case Sakit = 'sakit';
    case Izin = 'izin';
    case Cuti = 'cuti';
    case DinasLuar = 'dinas_luar';
    case Alpa = 'alpa';

    public function getLabel(): string
    {
        return match ($this) {
            self::Hadir => 'Hadir',
            self::Sakit => 'Sakit',
            self::Izin => 'Izin',
            self::Cuti => 'Cuti',
            self::DinasLuar => 'Dinas luar',
            self::Alpa => 'Alpa',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Hadir, self::DinasLuar => 'success',
            self::Sakit => 'info',
            self::Izin, self::Cuti => 'warning',
            self::Alpa => 'danger',
        };
    }
}
