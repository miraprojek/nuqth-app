<?php

namespace App\Accounting\PostingRules;

use App\Accounting\DraftJurnal;
use App\Accounting\PetaAkun;
use App\Enums\SumberJurnal;

/** Pembayaran gaji: D Utang Gaji / K Kas/Bank (SPEC §9 butir 1). */
final class GajiDibayar
{
    public static function entri(PetaAkun $akun, string $tanggal, ?int $unitId, int $akunKasId, int $neto, string $keterangan, int $periodeId): DraftJurnal
    {
        return Sederhana::jurnal(SumberJurnal::Gaji, $tanggal, $unitId, $keterangan,
            [[$akun->id(PetaAkun::UTANG_GAJI), $neto]], [[$akunKasId, $neto]], 'gaji_periode', $periodeId);
    }
}
