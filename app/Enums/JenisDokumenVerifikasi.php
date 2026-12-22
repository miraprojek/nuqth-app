<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Jenis dokumen ber-QR verifikasi (Tahap 12D-1, D-164). Prefiks kode: R., ASTS., KHS., ANL., PRF., T., IJZ. */
enum JenisDokumenVerifikasi: string implements HasLabel
{
    case RaporPondok = 'rapor_pondok';
    case RaporFormal = 'rapor_formal';
    case Asts = 'asts';
    case Khs = 'khs';
    case Analitik = 'analitik';
    case Profil = 'profil';
    case Transkrip = 'transkrip';
    case Ijazah = 'ijazah';

    public function getLabel(): string
    {
        return match ($this) {
            self::RaporPondok => 'Rapor Pondok TMI',
            self::RaporFormal => 'Rapor Kurikulum Merdeka',
            self::Asts => 'Laporan ASTS',
            self::Khs => 'Kartu Hasil Studi (KHS)',
            self::Analitik => 'Laporan Analitik Hasil Belajar',
            self::Profil => 'Profil Perkembangan Santri',
            self::Transkrip => 'Transkrip Nilai',
            self::Ijazah => 'Ijazah',
        };
    }

    public function prefiks(): string
    {
        return match ($this) {
            self::RaporPondok, self::RaporFormal => 'R',
            self::Asts => 'ASTS',
            self::Khs => 'KHS',
            self::Analitik => 'ANL',
            self::Profil => 'PRF',
            self::Transkrip => 'T',
            self::Ijazah => 'IJZ',
        };
    }

    /** Izin yang dibutuhkan untuk menerbitkan kode jenis ini. */
    public function izinTerbit(): string
    {
        return match ($this) {
            self::Analitik, self::Profil => 'analitik.cetak',
            self::Transkrip => 'transkrip.cetak',
            self::Ijazah => 'ijazah.setujui',
            default => 'rapor.cetak',
        };
    }
}
