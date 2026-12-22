<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Jenis berkas Pusat Impor Data (SPEC §6.1). */
enum JenisImpor: string implements HasLabel
{
    case Santri = 'santri';
    case Wali = 'wali';
    case Pegawai = 'pegawai';
    case Alumni = 'alumni';

    public function getLabel(): string
    {
        return match ($this) {
            self::Santri => istilah('santri'),
            self::Wali => istilah('wali'),
            self::Pegawai => istilah('ustadz').' & tendik',
            self::Alumni => 'Alumni lama',
        };
    }
}
