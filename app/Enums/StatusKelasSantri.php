<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Status riwayat kelas santri (SPEC §7.3). */
enum StatusKelasSantri: string implements HasColor, HasLabel
{
    case Aktif = 'aktif';
    case Naik = 'naik';
    case Tinggal = 'tinggal';
    case Lulus = 'lulus';
    case Pindah = 'pindah';

    public function getLabel(): string
    {
        return match ($this) {
            self::Aktif => 'Aktif',
            self::Naik => 'Naik kelas',
            self::Tinggal => 'Tinggal kelas',
            self::Lulus => 'Lulus',
            self::Pindah => 'Pindah/keluar',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Aktif => 'success',
            self::Naik => 'info',
            self::Tinggal => 'warning',
            self::Lulus => 'primary',
            self::Pindah => 'gray',
        };
    }
}
