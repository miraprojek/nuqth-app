<?php

namespace App\Accounting\PostingRules;

use App\Accounting\DraftJurnal;
use App\Accounting\PetaAkun;
use App\Enums\SumberJurnal;

/** Tabungan santri (titipan milik santri = liabilitas): setor D Kas / K Utang Tabungan; tarik sebaliknya. */
final class MutasiTabungan
{
    public static function entri(PetaAkun $akun, bool $setor, string $tanggal, int $unitId, int $akunKasId, int $jumlah, string $keterangan, int $mutasiId, int $santriId): DraftJurnal
    {
        $kas = [$akunKasId, $jumlah];
        $utang = [$akun->id(PetaAkun::UTANG_TABUNGAN), $jumlah];

        return Sederhana::jurnal(SumberJurnal::Tabungan, $tanggal, $unitId, $keterangan,
            [$setor ? $kas : $utang], [$setor ? $utang : $kas], 'tabungan_mutasi', $mutasiId, santriId: $santriId);
    }
}
