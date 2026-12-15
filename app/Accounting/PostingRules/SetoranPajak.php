<?php

namespace App\Accounting\PostingRules;

use App\Accounting\DraftJurnal;
use App\Accounting\PetaAkun;
use App\Enums\SumberJurnal;

/** Setor PPh 21/23 ke kas negara: D Utang Pajak / K Kas/Bank. */
final class SetoranPajak
{
    public static function entri(PetaAkun $akun, string $tanggal, int $akunKasId, int $jumlah, string $keterangan, int $setorId): DraftJurnal
    {
        return Sederhana::jurnal(SumberJurnal::Pajak, $tanggal, null, $keterangan,
            [[$akun->id(PetaAkun::UTANG_PAJAK), $jumlah]], [[$akunKasId, $jumlah]], 'pajak_setor', $setorId);
    }
}
