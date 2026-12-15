<?php

namespace App\Accounting\PostingRules;

use App\Accounting\DraftJurnal;
use App\Accounting\PetaAkun;
use App\Enums\Dana;
use App\Enums\SumberJurnal;

/** Faktur vendor diakui: D Beban/Aset/Persediaan / K Utang Usaha. */
final class UtangDicatat
{
    public static function entri(PetaAkun $akun, string $tanggal, ?int $unitId, int $akunDebitId, int $jumlah, Dana $dana, string $keterangan, int $utangId): DraftJurnal
    {
        return Sederhana::jurnal(SumberJurnal::Utang, $tanggal, $unitId, $keterangan,
            [[$akunDebitId, $jumlah]], [[$akun->id(PetaAkun::UTANG_USAHA), $jumlah]], 'utang', $utangId, $dana);
    }
}
