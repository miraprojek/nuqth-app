<?php

namespace App\Accounting\PostingRules;

use App\Accounting\DraftJurnal;
use App\Accounting\PetaAkun;
use App\Enums\SumberJurnal;

/**
 * Koperasi & laundry (SPEC §9 butir 1): top-up saldo (D Kas / K Utang Saldo Santri), penjualan tunai/saldo
 * (D Kas atau Utang Saldo / K Pendapatan Koperasi + D HPP / K Persediaan untuk outlet barang),
 * pembelian stok (D Persediaan / K Kas atau Utang Usaha), selisih stok opname.
 */
final class Koperasi
{
    public static function topup(PetaAkun $akun, string $tanggal, int $unitId, int $akunKasId, int $jumlah, string $keterangan, int $topupId, int $santriId): DraftJurnal
    {
        return Sederhana::jurnal(SumberJurnal::Koperasi, $tanggal, $unitId, $keterangan,
            [[$akunKasId, $jumlah]], [[$akun->id(PetaAkun::UTANG_SALDO_SANTRI), $jumlah]], 'topup_request', $topupId, santriId: $santriId);
    }

    /** @param  int|null  $akunKasId  null = dibayar dengan saldo santri */
    public static function penjualan(PetaAkun $akun, string $tanggal, ?int $unitId, ?int $akunKasId, int $total, int $hpp, string $keterangan, int $penjualanId, ?int $santriId): DraftJurnal
    {
        $debit = [[$akunKasId ?? $akun->id(PetaAkun::UTANG_SALDO_SANTRI), $total]];
        $kredit = [[$akun->id(PetaAkun::PENDAPATAN_KOPERASI), $total]];

        if ($hpp > 0) {
            $debit[] = [$akun->id(PetaAkun::HPP_KOPERASI), $hpp, 'Harga pokok penjualan'];
            $kredit[] = [$akun->id(PetaAkun::PERSEDIAAN), $hpp, 'Persediaan keluar'];
        }

        return Sederhana::jurnal(SumberJurnal::Koperasi, $tanggal, $unitId, $keterangan, $debit, $kredit, 'penjualan', $penjualanId, santriId: $santriId);
    }

    public static function pembelianStok(PetaAkun $akun, string $tanggal, ?int $unitId, int $akunKreditId, int $nilai, string $keterangan, int $mutasiId): DraftJurnal
    {
        return Sederhana::jurnal(SumberJurnal::Koperasi, $tanggal, $unitId, $keterangan,
            [[$akun->id(PetaAkun::PERSEDIAAN), $nilai]], [[$akunKreditId, $nilai]], 'stok_mutasi', $mutasiId);
    }

    /** @param  int  $selisih  nilai fisik − buku (negatif = kurang) */
    public static function selisihOpname(PetaAkun $akun, string $tanggal, ?int $unitId, int $selisih, string $keterangan, int $mutasiId): DraftJurnal
    {
        $persediaan = $akun->id(PetaAkun::PERSEDIAAN);
        $beban = $akun->id(PetaAkun::BEBAN_SELISIH_PERSEDIAAN);
        $nilai = abs($selisih);

        return Sederhana::jurnal(SumberJurnal::Koperasi, $tanggal, $unitId, $keterangan,
            [[$selisih < 0 ? $beban : $persediaan, $nilai]], [[$selisih < 0 ? $persediaan : $beban, $nilai]], 'stok_mutasi', $mutasiId);
    }
}
