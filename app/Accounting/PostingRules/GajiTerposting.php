<?php

namespace App\Accounting\PostingRules;

use App\Accounting\DraftJurnal;
use App\Accounting\PetaAkun;
use App\Enums\SumberJurnal;

/**
 * Gaji & honor periode (SPEC §9 butir 1): D Beban Gaji (per akun komponen) / K Utang Gaji (neto),
 * K Utang Pajak (PPh 21), K Piutang Pegawai (cicilan pinjaman), K akun potongan lain.
 */
final class GajiTerposting
{
    /**
     * @param  array<int, int>  $beban  akun_id → jumlah
     * @param  array<int, int>  $potongan  akun_id → jumlah
     */
    public static function entri(PetaAkun $akun, string $tanggal, ?int $unitId, array $beban, array $potongan, string $keterangan, int $periodeId): DraftJurnal
    {
        $neto = array_sum($beban) - array_sum($potongan);
        $debit = [];
        $kredit = [];

        foreach ($beban as $akunId => $jumlah) {
            $debit[] = [$akunId, $jumlah];
        }

        foreach ($potongan as $akunId => $jumlah) {
            $kredit[] = [$akunId, $jumlah];
        }

        $kredit[] = [$akun->id(PetaAkun::UTANG_GAJI), $neto, 'Gaji neto terutang'];

        return Sederhana::jurnal(SumberJurnal::Gaji, $tanggal, $unitId, $keterangan, $debit, $kredit, 'gaji_periode', $periodeId);
    }
}
