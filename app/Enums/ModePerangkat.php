<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Apa yang dicatat saat kartu ditempel / wajah dikenali di perangkat. */
enum ModePerangkat: string implements HasLabel
{
    case Harian = 'harian';
    case Kedatangan = 'kedatangan';
    case Pegawai = 'pegawai';

    public function getLabel(): string
    {
        return match ($this) {
            self::Harian => 'Absen harian '.mb_strtolower(istilah('santri')),
            self::Kedatangan => 'Kedatangan '.mb_strtolower(istilah('santri')).' setelah libur',
            self::Pegawai => 'Absen masuk/pulang pegawai',
        };
    }

    public function jenisOrang(): JenisOrang
    {
        return $this === self::Pegawai ? JenisOrang::Pegawai : JenisOrang::Santri;
    }
}
