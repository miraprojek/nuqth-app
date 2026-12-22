<?php

namespace App\Support\Waktu;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Tanggal Hijriah tabular (kalender sipil, perkiraan ±1 hari terhadap rukyat/hisab resmi).
 * Hanya untuk tampilan layar; penetapan awal bulan tetap mengikuti pengumuman resmi.
 */
final class Hijriah
{
    public const BULAN = [1 => 'Muharram', 'Safar', 'Rabiul Awal', 'Rabiul Akhir', 'Jumadil Awal', 'Jumadil Akhir',
        'Rajab', "Sya'ban", 'Ramadhan', 'Syawal', "Dzulqa'dah", 'Dzulhijjah'];

    /** Nama bulan Hijriah berbahasa Arab untuk rapor versi Arab (Tahap 12D-1). */
    public const BULAN_ARAB = [1 => 'محرم', 'صفر', 'ربيع الأول', 'ربيع الآخر', 'جمادى الأولى', 'جمادى الآخرة',
        'رجب', 'شعبان', 'رمضان', 'شوال', 'ذو القعدة', 'ذو الحجة'];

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

    /** Kebalikan dari(): tanggal Hijriah tabular → Masehi (Tahap 12D-1). */
    public static function keMasehi(int $hari, int $bulan, int $tahun): CarbonImmutable
    {
        $jdn = intdiv(11 * $tahun + 3, 30) + 354 * $tahun + 30 * $bulan - intdiv($bulan - 1, 2) + $hari + 1948440 - 385;

        $a = $jdn + 32044;
        $b = intdiv(4 * $a + 3, 146097);
        $c = $a - intdiv(146097 * $b, 4);
        $d = intdiv(4 * $c + 3, 1461);
        $e = $c - intdiv(1461 * $d, 4);
        $m = intdiv(5 * $e + 2, 153);

        return CarbonImmutable::create(
            100 * $b + $d - 4800 + intdiv($m, 10),
            $m + 3 - 12 * intdiv($m, 10),
            $e - intdiv(153 * $m + 2, 5) + 1,
        )->startOfDay();
    }
}
