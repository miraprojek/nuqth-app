<?php

namespace App\Accounting\PostingRules;

use App\Accounting\DraftJurnal;
use App\Enums\Dana;
use App\Enums\SumberJurnal;

/** Belanja Dana BOS (dana dengan pembatasan): D Beban sesuai baris RKAS / K Kas/Bank BOS. */
final class RealisasiBos
{
    public static function entri(string $tanggal, ?int $unitId, int $akunBebanId, int $akunKasId, int $jumlah, string $keterangan, int $realisasiId): DraftJurnal
    {
        return Sederhana::jurnal(SumberJurnal::Bos, $tanggal, $unitId, $keterangan,
            [[$akunBebanId, $jumlah]], [[$akunKasId, $jumlah]], 'bos_realisasi', $realisasiId, Dana::DenganPembatasan);
    }
}
