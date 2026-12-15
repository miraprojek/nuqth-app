<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Jenis pegawai (SPEC §7.2). Label ustadz memakai istilah pondok di UI. */
enum JenisPegawai: string implements HasLabel
{
    case Ustadz = 'ustadz';
    case Tendik = 'tendik';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ustadz => istilah('ustadz'),
            self::Tendik => 'Tenaga kependidikan',
        };
    }
}
