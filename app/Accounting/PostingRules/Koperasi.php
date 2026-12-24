<?php

namespace App\Accounting\PostingRules;

use App\Accounting\DraftJurnal;
use App\Accounting\PetaAkun;
use App\Enums\SumberJurnal;
use App\Support\Koperasi\AlokasiShu;

/**
 * Koperasi & laundry (SPEC §9 butir 1): top-up saldo (D Kas / K Utang Saldo Santri), penjualan tunai/saldo
 * (D Kas atau Utang Saldo / K Pendapatan Koperasi + D HPP / K Persediaan untuk outlet barang),
 * pembelian stok (D Persediaan / K Kas atau Utang Usaha), selisih stok opname, selisih & setoran shift kasir.
 */
final class Koperasi
{
    public static function topup(PetaAkun $akun, string $tanggal, int $unitId, int $akunKasId, int $jumlah, string $keterangan, int $topupId, int $santriId): DraftJurnal
    {
        return Sederhana::jurnal(SumberJurnal::Koperasi, $tanggal, $unitId, $keterangan,
            [[$akunKasId, $jumlah]], [[$akun->id(PetaAkun::UTANG_SALDO_SANTRI), $jumlah]], 'topup_request', $topupId, santriId: $santriId);
    }

    /**
     * @param  int|null  $akunKasId  null = dibayar dengan saldo
     * @param  string  $utang  akun saldo yang berkurang: santri atau pegawai
     */
    public static function penjualan(PetaAkun $akun, string $tanggal, ?int $unitId, ?int $akunKasId, int $total, int $hpp, string $keterangan, int $penjualanId, ?int $santriId, string $utang = PetaAkun::UTANG_SALDO_SANTRI): DraftJurnal
    {
        $debit = [[$akunKasId ?? $akun->id($utang), $total]];
        $kredit = [[$akun->id(PetaAkun::PENDAPATAN_KOPERASI), $total]];

        if ($hpp > 0) {
            $debit[] = [$akun->id(PetaAkun::HPP_KOPERASI), $hpp, 'Harga pokok penjualan'];
            $kredit[] = [$akun->id(PetaAkun::PERSEDIAAN), $hpp, 'Persediaan keluar'];
        }

        return Sederhana::jurnal(SumberJurnal::Koperasi, $tanggal, $unitId, $keterangan, $debit, $kredit, 'penjualan', $penjualanId, santriId: $santriId);
    }

    public static function pembelianStok(PetaAkun $akun, string $tanggal, ?int $unitId, int $akunKreditId, int $nilai, string $keterangan, int $sumberId, string $sumber = 'stok_mutasi'): DraftJurnal
    {
        return Sederhana::jurnal(SumberJurnal::Koperasi, $tanggal, $unitId, $keterangan,
            [[$akun->id(PetaAkun::PERSEDIAAN), $nilai]], [[$akunKreditId, $nilai]], $sumber, $sumberId);
    }

    /**
     * Satu jurnal shift: selisih kas ke Beban Selisih Kas (kurang = debit, lebih = kredit) dan setoran ke kas/bank tujuan.
     *
     * @param  int  $selisih  uang fisik − kas seharusnya
     */
    public static function shift(PetaAkun $akun, string $tanggal, ?int $unitId, int $akunKasId, ?int $akunTujuanId, int $selisih, int $setoran, string $keterangan, int $shiftId): DraftJurnal
    {
        $beban = $akun->id(PetaAkun::BEBAN_SELISIH_KAS);

        return Sederhana::jurnal(SumberJurnal::Koperasi, $tanggal, $unitId, $keterangan,
            [[$beban, max(0, -$selisih), 'Kas laci kurang'], [$akunKasId, max(0, $selisih), 'Kas laci lebih'], [$akunTujuanId ?? $akunKasId, $setoran, 'Setoran shift']],
            [[$akunKasId, max(0, -$selisih), 'Kas laci kurang'], [$beban, max(0, $selisih), 'Kas laci lebih'], [$akunKasId, $setoran, 'Setoran shift']],
            'koperasi_shift', $shiftId);
    }

    /** @param  int  $selisih  nilai fisik − buku (negatif = kurang) */
    public static function selisihOpname(PetaAkun $akun, string $tanggal, ?int $unitId, int $selisih, string $keterangan, int $sumberId, string $sumber = 'stok_mutasi'): DraftJurnal
    {
        $persediaan = $akun->id(PetaAkun::PERSEDIAAN);
        $beban = $akun->id(PetaAkun::BEBAN_SELISIH_PERSEDIAAN);
        $nilai = abs($selisih);

        return Sederhana::jurnal(SumberJurnal::Koperasi, $tanggal, $unitId, $keterangan,
            [[$selisih < 0 ? $beban : $persediaan, $nilai]], [[$selisih < 0 ? $persediaan : $beban, $nilai]], $sumber, $sumberId);
    }

    /**
     * SHU disahkan (D-213): surplus tahun lalu sudah di aset neto, jadi hanya dipindah ke pos yang ditetapkan. Total aset neto tetap.
     *
     * @param  array<string, array{bp: int, nominal: int}>  $pos  kunci `AlokasiShu::POS`
     */
    public static function shu(PetaAkun $akun, string $tanggal, int $unitId, array $pos, int $sisa, string $keterangan, int $shuId): DraftJurnal
    {
        $kredit = [];

        foreach ($pos as $kunci => $p) {
            $kredit[] = [$akun->id(AlokasiShu::POS[$kunci]['akun']), $p['nominal'], AlokasiShu::POS[$kunci]['nama']];
        }

        $kredit[] = [$akun->id(PetaAkun::SHU_CADANGAN), $sisa, 'Sisa pembulatan alokasi SHU'];

        return Sederhana::jurnal(SumberJurnal::Koperasi, $tanggal, $unitId, $keterangan, [[$akun->id(PetaAkun::ASET_NETO_TANPA), array_sum(array_column($kredit, 1))]], $kredit, 'koperasi_shu', $shuId);
    }

    /** Reward disetujui (D-216): beban dan utang saldo pegawai. Dari insentif SHU, pos yang ditetapkan juga dilepas kembali ke aset neto. */
    public static function reward(PetaAkun $akun, string $tanggal, int $unitId, int $total, bool $dariShu, string $keterangan, int $rewardId): DraftJurnal
    {
        return Sederhana::jurnal(SumberJurnal::Koperasi, $tanggal, $unitId, $keterangan,
            [[$akun->id(PetaAkun::BEBAN_REWARD), $total], [$akun->id(PetaAkun::SHU_INSENTIF), $dariShu ? $total : 0, 'Insentif SHU dipakai']],
            [[$akun->id(PetaAkun::UTANG_SALDO_PEGAWAI), $total], [$akun->id(PetaAkun::ASET_NETO_TANPA), $dariShu ? $total : 0, 'Insentif SHU dipakai']], 'reward_pegawai', $rewardId);
    }
}
