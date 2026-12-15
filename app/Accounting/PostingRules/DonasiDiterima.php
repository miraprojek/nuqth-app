<?php

namespace App\Accounting\PostingRules;

use App\Accounting\DraftJurnal;
use App\Accounting\PetaAkun;
use App\Enums\Dana;
use App\Enums\SumberJurnal;

/**
 * Donasi/infak (SPEC §9 butir 1, ISAK 35): D Kas / K Sumbangan Tidak Terikat (dana tanpa pembatasan)
 * atau K Sumbangan Terikat (dana dengan pembatasan — kampanye program/wakaf).
 */
final class DonasiDiterima
{
    public static function entri(PetaAkun $akun, string $tanggal, ?int $unitId, int $akunKasId, int $jumlah, Dana $dana, string $keterangan, int $donasiId): DraftJurnal
    {
        $pendapatan = $dana === Dana::DenganPembatasan ? PetaAkun::SUMBANGAN_DENGAN : PetaAkun::SUMBANGAN_TANPA;

        return Sederhana::jurnal(SumberJurnal::Donasi, $tanggal, $unitId, $keterangan,
            [[$akunKasId, $jumlah]], [[$akun->id($pendapatan), $jumlah]], 'donasi', $donasiId, $dana);
    }
}
