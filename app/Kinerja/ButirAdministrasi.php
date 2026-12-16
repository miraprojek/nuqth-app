<?php

namespace App\Kinerja;

/** Checklist perangkat administrasi ustadz per semester (SPEC §6.8). Kunci tetap; label boleh diganti lewat pengaturan di masa depan. */
final class ButirAdministrasi
{
    public const DAFTAR = [
        'prota' => 'Program tahunan (Prota)',
        'prosem' => 'Program semester (Promes)',
        'modul_ajar' => 'Modul ajar / RPP',
        'kktp' => 'Kriteria ketercapaian tujuan pembelajaran (KKTP)',
        'asesmen' => 'Instrumen asesmen',
        'remedial' => 'Program remedial & pengayaan',
    ];

    /** @return list<string> */
    public static function kunci(): array
    {
        return array_keys(self::DAFTAR);
    }
}
