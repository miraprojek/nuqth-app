<?php

namespace App\Support\Waktu;

use Carbon\CarbonInterface;

/**
 * Tanggal Hijriah tabular (kalender sipil, perkiraan ±1 hari terhadap rukyat/hisab resmi).
 * Hanya untuk tampilan layar; penetapan awal bulan tetap mengikuti pengumuman resmi.
 */
final class Hijriah
{
    public const BULAN = [1 => 'Muharram', 'Safar', 'Rabiul Awal', 'Rabiul Akhir', 'Jumadil Awal', 'Jumadil Akhir',
        'Rajab', "Sya'ban", 'Ramadhan', 'Syawal', "Dzulqa'dah", 'Dzulhijjah'];

    /** @return array{hari: int, bulan: int, tahun: int, teks: string} */
    public static function dari(CarbonInterface $t): array
    {
        $a = intdiv(14 - (int) $t->month, 12);
        $y = (int) $t->year + 4800 - $a;
        $m = (int) $t->month + 12 * $a - 3;
        $jdn = (int) $t->day + intdiv(153 * $m + 2, 5) + 365 * $y + intdiv($y, 4) - intdiv($y, 100) + intdiv($y, 400) - 32045;

        $l = $jdn - 1948440 + 10632;
        $n = intdiv($l - 1, 10631);
        $l = $l - 10631 * $n + 354;
        $j = intdiv(10985 - $l, 5316) * intdiv(50 * $l, 17719) + intdiv($l, 5670) * intdiv(43 * $l, 15238);
        $l = $l - intdiv(30 - $j, 15) * intdiv(17719 * $j, 50) - intdiv($j, 16) * intdiv(15238 * $j, 43) + 29;
        $bulan = intdiv(24 * $l, 709);
        $hari = $l - intdiv(709 * $bulan, 24);
        $tahun = 30 * $n + $j - 30;

        return ['hari' => $hari, 'bulan' => $bulan, 'tahun' => $tahun, 'teks' => $hari.' '.self::BULAN[$bulan].' '.$tahun.' H'];
    }
}
