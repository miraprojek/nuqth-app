<?php

namespace App\Accounting\PostingRules;

use App\Accounting\DraftJurnal;
use App\Accounting\PetaAkun;
use App\Enums\SumberJurnal;

/** Pengembalian saldo titipan (lebih bayar) ke wali: D Titipan Santri / K Kas/Bank (D-082). */
final class TitipanDikembalikan
{
    public static function entri(PetaAkun $akun, string $tanggal, int $unitId, int $akunKasId, int $jumlah, string $keterangan, int $mutasiId, int $santriId): DraftJurnal
    {
        return Sederhana::jurnal(SumberJurnal::Titipan, $tanggal, $unitId, $keterangan,
            [[$akun->id(PetaAkun::TITIPAN_SANTRI), $jumlah]], [[$akunKasId, $jumlah]], 'titipan_mutasi', $mutasiId, santriId: $santriId);
    }
}
