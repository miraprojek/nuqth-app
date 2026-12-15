<?php

namespace App\Accounting\PostingRules;

use App\Accounting\BarisJurnal;
use App\Accounting\DraftJurnal;
use App\Accounting\PetaAkun;
use App\Enums\Dana;
use App\Enums\SumberJurnal;

/**
 * Penutupan tahun buku: saldo akun pendapatan & beban dinolkan ke aset neto (ISAK 35):
 * dana tanpa pembatasan → Aset Neto Tanpa Pembatasan, dana dengan pembatasan → Aset Neto Dengan Pembatasan.
 * Tanpa saldo nominal → null.
 */
final class PenutupanTahun
{
    /**
     * @param  list<array{akun_id: int, dana: Dana, bersih: int}>  $saldoNominal  bersih = Σ debit − Σ kredit setahun per akun × dana
     */
    public static function entri(PetaAkun $akun, string $tanggal, int $tahun, array $saldoNominal, ?int $unitId = null): ?DraftJurnal
    {
        $baris = [];
        $surplus = [];

        foreach ($saldoNominal as $s) {
            if ($s['bersih'] === 0) {
                continue;
            }

            // Nolkan: saldo debit dikredit, saldo kredit didebit.
            $baris[] = $s['bersih'] > 0
                ? BarisJurnal::kredit($s['akun_id'], $s['bersih'], $s['dana'], 'Penutupan')
                : BarisJurnal::debit($s['akun_id'], -$s['bersih'], $s['dana'], 'Penutupan');
            // Surplus (kredit bersih) per dana.
            $surplus[$s['dana']->value] = ($surplus[$s['dana']->value] ?? 0) - $s['bersih'];
        }

        foreach ($surplus as $dana => $jumlah) {
            if ($jumlah === 0) {
                continue;
            }

            $akunNeto = $akun->id($dana === Dana::DenganPembatasan->value ? PetaAkun::ASET_NETO_DENGAN : PetaAkun::ASET_NETO_TANPA);
            $baris[] = $jumlah > 0
                ? BarisJurnal::kredit($akunNeto, $jumlah, Dana::from($dana), 'Surplus tahun '.$tahun)
                : BarisJurnal::debit($akunNeto, -$jumlah, Dana::from($dana), 'Defisit tahun '.$tahun);
        }

        return $baris === [] ? null : new DraftJurnal($tanggal, "Penutupan tahun buku {$tahun}", SumberJurnal::Penutupan, $baris, $unitId, 'periode_akuntansi', null);
    }
}
