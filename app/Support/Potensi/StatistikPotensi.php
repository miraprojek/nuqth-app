<?php

namespace App\Support\Potensi;

/** Statistik murni modul potensi (SPEK-ANALISIS-POTENSI §A7): persentil kelas, KR-20, alpha Cronbach, dan analisis butir. */
final class StatistikPotensi
{
    /** Di bawah jumlah ini reliabilitas tidak ditafsirkan. */
    public const N_MINIMAL = 10;

    private const R_MINIMAL = 0.2;

    /** @param  list<float|int>  $x */
    public static function rata(array $x): float
    {
        return $x === [] ? 0.0 : array_sum($x) / count($x);
    }

    /**
     * Ragam populasi (pembagi n), sesuai rumus KR-20.
     *
     * @param  list<float|int>  $x
     */
    public static function ragam(array $x): float
    {
        $r = self::rata($x);

        return self::rata(array_map(fn (float|int $v): float => ($v - $r) ** 2, $x));
    }

    /**
     * Persentil kelas = (di bawah + 0,5 × sama) / n × 100.
     *
     * @param  list<float|int>  $kelas
     */
    public static function persentil(array $kelas, float|int $nilai): ?float
    {
        if ($kelas === []) {
            return null;
        }

        $bawah = count(array_filter($kelas, fn (float|int $v): bool => $v < $nilai));
        $sama = count(array_filter($kelas, fn (float|int $v): bool => (float) $v === (float) $nilai));

        return round(($bawah + 0.5 * $sama) / count($kelas) * 100, 1);
    }

    /**
     * Alpha Cronbach dari matriks responden × butir. Untuk data 0/1 nilainya sama dengan KR-20.
     *
     * @param  list<list<float|int>>  $matriks
     */
    public static function alpha(array $matriks): ?float
    {
        $k = count($matriks[0] ?? []);
        $varTotal = self::ragam(array_map(array_sum(...), $matriks));

        if ($k < 2 || $varTotal <= 0) {
            return null;
        }

        $varButir = 0.0;

        for ($i = 0; $i < $k; $i++) {
            $varButir += self::ragam(array_column($matriks, $i));
        }

        return round($k / ($k - 1) * (1 - $varButir / $varTotal), 3);
    }

    public static function tafsir(?float $r, int $n): string
    {
        return match (true) {
            $n < self::N_MINIMAL || $r === null => 'Data belum cukup',
            $r >= 0.8 => 'Sangat baik',
            $r >= 0.7 => 'Baik',
            $r >= 0.6 => 'Cukup',
            default => 'Perlu ditinjau',
        };
    }

    /**
     * Analisis satu dimensi YA_TIDAK: KR-20, proporsi Ya, dan korelasi butir–sisa.
     *
     * @param  list<list<int>>  $matriks  responden × butir (0/1)
     * @return array{n: int, kr20: float|null, tafsir: string, butir: list<array{p: float, r: float|null, catatan: string}>}
     */
    public static function dimensi(array $matriks): array
    {
        $n = count($matriks);
        $total = array_map(array_sum(...), $matriks);
        $butir = [];

        for ($i = 0, $k = count($matriks[0] ?? []); $i < $k; $i++) {
            $x = array_column($matriks, $i);
            $r = self::korelasi($x, array_map(fn (int|float $t, int $v): int|float => $t - $v, $total, $x));
            $butir[] = [
                'p' => round(self::rata($x), 2),
                'r' => $r,
                'catatan' => match (true) {
                    $n < self::N_MINIMAL => '',
                    $r === null => 'jawaban seragam',
                    $r < self::R_MINIMAL => 'daya beda rendah',
                    default => '',
                },
            ];
        }

        $kr = self::alpha($matriks);

        return ['n' => $n, 'kr20' => $kr, 'tafsir' => self::tafsir($kr, $n), 'butir' => $butir];
    }

    /**
     * Korelasi Pearson; null bila salah satu variabel tidak bervariasi.
     *
     * @param  list<float|int>  $x
     * @param  list<float|int>  $y
     */
    public static function korelasi(array $x, array $y): ?float
    {
        $penyebut = sqrt(self::ragam($x) * self::ragam($y));

        if ($penyebut <= 0) {
            return null;
        }

        $rx = self::rata($x);
        $ry = self::rata($y);

        return round(self::rata(array_map(fn (float|int $a, float|int $b): float => ($a - $rx) * ($b - $ry), $x, $y)) / $penyebut, 2);
    }
}
