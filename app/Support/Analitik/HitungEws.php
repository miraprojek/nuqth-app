<?php

namespace App\Support\Analitik;

use App\Support\Format\AngkaId;

/**
 * Peringatan dini (EWS, Tahap 12D-1, murni). Alasan: rata-rata turun ≥ X poin dari semester sebelumnya, ≥ Y mapel
 * di bawah KKM, alpa ≥ Z hari. Merah = turun + ≥ 1 alasan lain; Kuning = ≥ 1 alasan; Hijau = tanpa alasan.
 */
final class HitungEws
{
    /**
     * @param  array{turun: int, mapel_bawah: int, alpa: int}  $aturan
     * @return array{status: 'merah'|'kuning'|'hijau', alasan: list<string>, turun: float|null}
     */
    public static function nilai(?float $rata, ?float $sebelum, int $mapelBawah, int $alpa, array $aturan): array
    {
        $turun = $rata !== null && $sebelum !== null ? round($sebelum - $rata, 2) : null;
        $alasan = [];
        $jatuh = $turun !== null && $turun >= $aturan['turun'];

        if ($jatuh) {
            $alasan[] = 'Rata-rata turun '.AngkaId::nilai($turun).' poin';
        }

        if ($mapelBawah >= $aturan['mapel_bawah']) {
            $alasan[] = "{$mapelBawah} mapel di bawah KKM";
        }

        if ($alpa >= $aturan['alpa']) {
            $alasan[] = "Alpa {$alpa} hari";
        }

        $status = match (true) {
            $jatuh && count($alasan) >= 2 => 'merah',
            $alasan !== [] => 'kuning',
            default => 'hijau',
        };

        return ['status' => $status, 'alasan' => $alasan, 'turun' => $turun];
    }
}
