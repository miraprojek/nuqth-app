<?php

namespace App\Accounting\PostingRules;

use App\Accounting\DraftJurnal;
use App\Accounting\PetaAkun;
use App\Enums\Dana;
use App\Enums\SumberJurnal;

/** Pelunasan utang usaha: D Utang Usaha (bruto) / K Kas (neto) / K Utang Pajak (PPh 23 dipotong). */
final class UtangDibayar
{
    public static function entri(PetaAkun $akun, string $tanggal, ?int $unitId, int $akunKasId, int $jumlah, int $pph23, Dana $dana, string $keterangan, int $bayarId): DraftJurnal
    {
        return Sederhana::jurnal(SumberJurnal::Utang, $tanggal, $unitId, $keterangan,
            [[$akun->id(PetaAkun::UTANG_USAHA), $jumlah]],
            [[$akunKasId, $jumlah - $pph23], [$akun->id(PetaAkun::UTANG_PAJAK), $pph23, 'PPh 23 dipotong']],
            'utang_pembayaran', $bayarId, $dana);
    }
}
