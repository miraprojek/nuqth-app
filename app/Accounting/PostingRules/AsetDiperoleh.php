<?php

namespace App\Accounting\PostingRules;

use App\Accounting\DraftJurnal;
use App\Enums\Dana;
use App\Enums\SumberJurnal;

/** Perolehan aset tetap: D Akun Aset / K Kas/Bank (tunai) atau K Utang Usaha (kredit). */
final class AsetDiperoleh
{
    public static function entri(string $tanggal, ?int $unitId, int $akunAsetId, int $akunKreditId, int $harga, Dana $dana, string $keterangan, int $asetId): DraftJurnal
    {
        return Sederhana::jurnal(SumberJurnal::Aset, $tanggal, $unitId, $keterangan,
            [[$akunAsetId, $harga]], [[$akunKreditId, $harga]], 'aset_tetap', $asetId, $dana);
    }
}
