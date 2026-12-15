<?php

namespace App\Accounting\PostingRules;

use App\Accounting\BarisJurnal;
use App\Accounting\DraftJurnal;
use App\Accounting\PetaAkun;
use App\Enums\Dana;
use App\Enums\SumberJurnal;

/**
 * Saldo awal: saldo setiap akun ditaruh di sisi saldo normalnya (saldo negatif = sisi sebaliknya).
 * Bila diminta, selisih aset − (liabilitas + aset neto) diseimbangkan ke Aset Neto Tanpa Pembatasan.
 */
final class SaldoAwal
{
    /**
     * @param  list<array{akun_id: int, normal_debit: bool, saldo: int, dana?: Dana}>  $saldo
     */
    public static function entri(PetaAkun $akun, string $tanggal, array $saldo, bool $seimbangkan, ?int $unitId = null): DraftJurnal
    {
        $baris = [];

        foreach ($saldo as $s) {
            if ($s['saldo'] === 0) {
                continue;
            }

            $dana = $s['dana'] ?? Dana::TanpaPembatasan;
            $sisiDebit = $s['normal_debit'] === ($s['saldo'] > 0);
            $baris[] = $sisiDebit
                ? BarisJurnal::debit($s['akun_id'], abs($s['saldo']), $dana, 'Saldo awal')
                : BarisJurnal::kredit($s['akun_id'], abs($s['saldo']), $dana, 'Saldo awal');
        }

        if ($seimbangkan) {
            foreach ((new DraftJurnal($tanggal, '', SumberJurnal::SaldoAwal, $baris))->selisihPerDana() as $dana => $selisih) {
                if ($selisih === 0) {
                    continue;
                }

                $akunNeto = $dana === Dana::DenganPembatasan->value ? PetaAkun::ASET_NETO_DENGAN : PetaAkun::ASET_NETO_TANPA;
                $baris[] = $selisih > 0
                    ? BarisJurnal::kredit($akun->id($akunNeto), $selisih, Dana::from($dana), 'Penyeimbang saldo awal')
                    : BarisJurnal::debit($akun->id($akunNeto), -$selisih, Dana::from($dana), 'Penyeimbang saldo awal');
            }
        }

        return new DraftJurnal($tanggal, 'Saldo awal pembukuan', SumberJurnal::SaldoAwal, $baris, $unitId, 'saldo_awal', null);
    }
}
