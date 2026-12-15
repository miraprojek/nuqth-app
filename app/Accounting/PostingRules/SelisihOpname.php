<?php

namespace App\Accounting\PostingRules;

use App\Accounting\BarisJurnal;
use App\Accounting\DraftJurnal;
use App\Accounting\PetaAkun;
use App\Enums\SumberJurnal;

/**
 * Selisih opname kas: fisik < buku → D Beban Selisih Kas / K Kas; fisik > buku → D Kas / K Pendapatan Lain-lain.
 * Selisih nol tidak membuat jurnal (null).
 */
final class SelisihOpname
{
    public static function entri(PetaAkun $akun, string $tanggal, int $akunKasId, int $selisih, int $opnameId): ?DraftJurnal
    {
        if ($selisih === 0) {
            return null;
        }

        $jumlah = abs($selisih);
        $baris = $selisih < 0
            ? [BarisJurnal::debit($akun->id(PetaAkun::BEBAN_SELISIH_KAS), $jumlah, keterangan: 'Kas kurang saat opname'), BarisJurnal::kredit($akunKasId, $jumlah, keterangan: 'Kas kurang saat opname')]
            : [BarisJurnal::debit($akunKasId, $jumlah, keterangan: 'Kas lebih saat opname'), BarisJurnal::kredit($akun->id(PetaAkun::PENDAPATAN_LAIN), $jumlah, keterangan: 'Kas lebih saat opname')];

        return new DraftJurnal($tanggal, 'Penyesuaian selisih opname kas', SumberJurnal::Opname, $baris, null, 'opname_kas', $opnameId);
    }
}
