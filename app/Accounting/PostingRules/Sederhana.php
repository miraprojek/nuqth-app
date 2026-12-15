<?php

namespace App\Accounting\PostingRules;

use App\Accounting\BarisJurnal;
use App\Accounting\DraftJurnal;
use App\Enums\Dana;
use App\Enums\SumberJurnal;

/**
 * Pembentuk jurnal dua sisi bersama: satu atau beberapa baris debit melawan beberapa baris kredit.
 * Dipakai posting rule Fase 7 agar tiap kejadian tetap satu kelas yang dapat diuji keseimbangannya.
 */
final class Sederhana
{
    /**
     * @param  list<array{0: int, 1: int, 2?: string|null}>  $debit  [akun_id, jumlah, keterangan?]
     * @param  list<array{0: int, 1: int, 2?: string|null}>  $kredit
     */
    public static function jurnal(SumberJurnal $sumber, string $tanggal, ?int $unitId, string $keterangan, array $debit, array $kredit, string $sumberType, int $sumberId, Dana $dana = Dana::TanpaPembatasan, ?int $santriId = null): DraftJurnal
    {
        $baris = [];

        foreach ($debit as $d) {
            if ($d[1] > 0) {
                $baris[] = BarisJurnal::debit($d[0], $d[1], $dana, $d[2] ?? $keterangan, $santriId);
            }
        }

        foreach ($kredit as $k) {
            if ($k[1] > 0) {
                $baris[] = BarisJurnal::kredit($k[0], $k[1], $dana, $k[2] ?? $keterangan, $santriId);
            }
        }

        return new DraftJurnal($tanggal, $keterangan, $sumber, $baris, $unitId, $sumberType, $sumberId);
    }
}
