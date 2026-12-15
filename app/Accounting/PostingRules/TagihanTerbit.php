<?php

namespace App\Accounting\PostingRules;

use App\Accounting\BarisJurnal;
use App\Accounting\DraftJurnal;
use App\Accounting\PetaAkun;
use App\Enums\Dana;
use App\Enums\SumberJurnal;

/**
 * Tagihan terbit (SPEC §9 butir 1): D Piutang Santri / K Pendapatan sesuai jenis & dana.
 * Penerbitan massal menghasilkan satu jurnal agregat per akun pendapatan × dana; rincian per santri
 * tetap di subledger `tagihan`.
 */
final class TagihanTerbit
{
    /**
     * @param  list<array{jumlah: int, akun_pendapatan_id: int, dana: Dana}>  $rincian
     */
    public static function entri(PetaAkun $akun, string $tanggal, ?int $unitId, string $keterangan, array $rincian, string $sumberType, int $sumberId, ?int $santriId = null): DraftJurnal
    {
        $piutang = [];
        $pendapatan = [];

        foreach ($rincian as $r) {
            if ($r['jumlah'] <= 0) {
                continue;
            }

            $piutang[$r['dana']->value] = ($piutang[$r['dana']->value] ?? 0) + $r['jumlah'];
            $kunci = $r['akun_pendapatan_id'].'|'.$r['dana']->value;
            $pendapatan[$kunci] = ($pendapatan[$kunci] ?? 0) + $r['jumlah'];
        }

        $baris = [];

        foreach ($piutang as $dana => $jumlah) {
            $baris[] = BarisJurnal::debit($akun->id(PetaAkun::PIUTANG_SANTRI), $jumlah, Dana::from($dana), 'Piutang '.mb_strtolower($keterangan), $santriId);
        }

        foreach ($pendapatan as $kunci => $jumlah) {
            [$akunId, $dana] = explode('|', $kunci);
            $baris[] = BarisJurnal::kredit((int) $akunId, $jumlah, Dana::from($dana), $keterangan);
        }

        return new DraftJurnal($tanggal, $keterangan, SumberJurnal::Tagihan, $baris, $unitId, $sumberType, $sumberId);
    }
}
