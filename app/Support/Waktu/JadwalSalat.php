<?php

namespace App\Support\Waktu;

use Carbon\CarbonInterface;

/**
 * Jadwal salat harian (kriteria Kemenag RI): Subuh −20°, Isya −18°, Asar mazhab Syafi'i (bayangan 1×),
 * ihtiyat ditambahkan (terbit dikurangi), imsak = Subuh − 10 menit. Algoritme astronomi ringkas
 * (akurasi ±1 menit) — cukup untuk layar bel; bukan pengganti jadwal resmi.
 */
final class JadwalSalat
{
    /** @return array<string, string> nama => "HH:MM" (imsak, subuh, terbit, dzuhur, ashar, maghrib, isya) */
    public static function untuk(CarbonInterface $tanggal, ?float $lintang = null, ?float $bujur = null, ?int $ihtiyat = null): array
    {
        $lat = $lintang ?? (float) pengaturan('salat.lintang', -6.2);
        $lng = $bujur ?? (float) pengaturan('salat.bujur', 106.816);
        $ih = ($ihtiyat ?? (int) pengaturan('salat.ihtiyat_menit', 2)) / 60;
        $tz = $tanggal->getOffset() / 3600;

        // Posisi matahari saat tengah hari lokal.
        $d = self::jd($tanggal) - 2451545.0;
        $g = deg2rad(fmod(357.529 + 0.98560028 * $d, 360));
        $q = fmod(280.459 + 0.98564736 * $d, 360);
        $l = deg2rad(fmod($q + 1.915 * sin($g) + 0.020 * sin(2 * $g), 360));
        $e = deg2rad(23.439 - 0.00000036 * $d);
        $ra = rad2deg(atan2(cos($e) * sin($l), cos($l))) / 15;
        $deklinasi = asin(sin($e) * sin($l));
        $eqt = $q / 15 - self::jam24($ra);
        $dzuhur = 12 + $tz - $lng / 15 - $eqt;

        $phi = deg2rad($lat);
        $sudut = function (float $derajat) use ($deklinasi, $phi): float {
            $x = (-sin(deg2rad($derajat)) - sin($deklinasi) * sin($phi)) / (cos($deklinasi) * cos($phi));

            return rad2deg(acos(max(-1.0, min(1.0, $x)))) / 15;
        };
        // Asar: tinggi matahari saat bayangan = 1× benda + bayangan tengah hari.
        $tinggiAsar = rad2deg(atan(1 / (1 + tan(abs($phi - $deklinasi)))));

        $subuh = $dzuhur - $sudut(20) + $ih;

        return [
            'imsak' => self::format($subuh - 10 / 60),
            'subuh' => self::format($subuh),
            'terbit' => self::format($dzuhur - $sudut(0.833) - $ih),
            'dzuhur' => self::format($dzuhur + $ih),
            'ashar' => self::format($dzuhur + $sudut(-$tinggiAsar) + $ih),
            'maghrib' => self::format($dzuhur + $sudut(0.833) + $ih),
            'isya' => self::format($dzuhur + $sudut(18) + $ih),
        ];
    }

    private static function jd(CarbonInterface $t): float
    {
        $y = (int) $t->year;
        $m = (int) $t->month;

        if ($m <= 2) {
            $y--;
            $m += 12;
        }

        $a = intdiv($y, 100);

        return floor(365.25 * ($y + 4716)) + floor(30.6001 * ($m + 1)) + $t->day + (2 - $a + intdiv($a, 4)) - 1524.5;
    }

    private static function jam24(float $jam): float
    {
        return fmod(fmod($jam, 24) + 24, 24);
    }

    private static function format(float $jam): string
    {
        $menit = (int) ceil(self::jam24($jam) * 60 - 0.0001); // dibulatkan ke atas (kehati-hatian)

        return sprintf('%02d:%02d', intdiv($menit, 60) % 24, $menit % 60);
    }
}
