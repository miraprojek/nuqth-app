<?php

namespace App\Accounting\PostingRules;

use App\Accounting\BarisJurnal;
use App\Accounting\DraftJurnal;
use App\Accounting\PetaAkun;
use App\Enums\SumberJurnal;

/**
 * Penyesuaian dari rekonsiliasi bank: biaya administrasi (D Beban Adm. Bank / K Bank) dan
 * jasa giro/bagi hasil (D Bank / K Pendapatan Jasa Giro). Tanpa keduanya → null.
 */
final class PenyesuaianRekonsiliasi
{
    public static function entri(PetaAkun $akun, string $tanggal, int $akunBankId, int $biayaBank, int $bunga, int $rekonsiliasiId): ?DraftJurnal
    {
        $baris = [];

        if ($biayaBank > 0) {
            $baris[] = BarisJurnal::debit($akun->id(PetaAkun::BEBAN_ADMIN_BANK), $biayaBank, keterangan: 'Biaya administrasi bank');
            $baris[] = BarisJurnal::kredit($akunBankId, $biayaBank, keterangan: 'Biaya administrasi bank');
        }

        if ($bunga > 0) {
            $baris[] = BarisJurnal::debit($akunBankId, $bunga, keterangan: 'Jasa giro/bagi hasil');
            $baris[] = BarisJurnal::kredit($akun->id(PetaAkun::PENDAPATAN_JASA_GIRO), $bunga, keterangan: 'Jasa giro/bagi hasil');
        }

        return $baris === [] ? null : new DraftJurnal($tanggal, 'Penyesuaian rekonsiliasi bank', SumberJurnal::Rekonsiliasi, $baris, null, 'rekonsiliasi_bank', $rekonsiliasiId);
    }
}
