<?php

namespace App\Accounting\PostingRules;

use App\Accounting\BarisJurnal;
use App\Accounting\DraftJurnal;
use App\Accounting\PetaAkun;
use App\Enums\Dana;
use App\Enums\JenisPotongan;
use App\Enums\SumberJurnal;

/**
 * Diskon/beasiswa/subsidi (SPEC §9 butir 1): diskon = D Potongan Pendapatan (pengurang pendapatan);
 * beasiswa = D Beban Beasiswa; subsidi = D Beban Subsidi; semuanya K Piutang Santri.
 */
final class PotonganTagihan
{
    public static function entri(PetaAkun $akun, string $tanggal, int $unitId, JenisPotongan $jenis, int $jumlah, Dana $dana, string $keterangan, int $potonganId, ?int $santriId = null): DraftJurnal
    {
        $akunDebit = match ($jenis) {
            JenisPotongan::Diskon => $akun->id(PetaAkun::POTONGAN_PENDAPATAN),
            JenisPotongan::Beasiswa => $akun->id(PetaAkun::BEBAN_BEASISWA),
            JenisPotongan::Subsidi => $akun->id(PetaAkun::BEBAN_SUBSIDI),
        };

        return new DraftJurnal($tanggal, $keterangan, SumberJurnal::Potongan, [
            BarisJurnal::debit($akunDebit, $jumlah, $dana, $keterangan, $santriId),
            BarisJurnal::kredit($akun->id(PetaAkun::PIUTANG_SANTRI), $jumlah, $dana, $keterangan, $santriId),
        ], $unitId, 'tagihan_potongan', $potonganId);
    }
}
