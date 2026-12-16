<?php

namespace App\Mutu;

/** Bidang kerja untuk RKT & SOP serta jenis dokumen resmi (SPEC §6.9). */
final class Bidang
{
    public const DAFTAR = [
        'kurikulum' => 'Kurikulum', 'kesiswaan' => 'Kesiswaan & pengasuhan', 'sarpras' => 'Sarana prasarana', 'humas' => 'Humas',
        'keuangan' => 'Keuangan', 'sdm' => 'SDM', 'mutu' => 'Penjaminan mutu',
    ];

    public const JENIS_DOKUMEN = [
        'sk' => 'Surat Keputusan', 'sop' => 'SOP', 'kebijakan' => 'Kebijakan', 'pedoman' => 'Pedoman', 'laporan' => 'Laporan',
        'akreditasi' => 'Akreditasi', 'lainnya' => 'Lainnya',
    ];

    public static function aturan(): string
    {
        return 'in:'.implode(',', array_keys(self::DAFTAR));
    }
}
