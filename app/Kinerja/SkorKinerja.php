<?php

namespace App\Kinerja;

/**
 * Rumus murni Kinerja Ustadz (SPEC §6.8, D-107).
 *  - Supervisi: Σ(skor/4 × bobot) / Σbobot × 100, skor tiap butir 1–4.
 *  - PKG/PKKS: rata-rata skor kompetensi (1–4) / 4 × 100, predikat Amat Baik ≥ 91, Baik ≥ 76, Cukup ≥ 61, Sedang ≥ 51, Kurang.
 */
final class SkorKinerja
{
    public const SKOR_MIN = 1;

    public const SKOR_MAKS = 4;

    /**
     * @param  list<array{kode: string, aspek?: string, bobot?: int|string}>  $butir
     * @param  array<string, int|string>  $skor
     */
    public static function berbobot(array $butir, array $skor): float
    {
        $total = 0.0;
        $bobot = 0;
        foreach ($butir as $b) {
            $w = max(1, (int) ($b['bobot'] ?? 1));
            $s = (int) ($skor[$b['kode']] ?? 0);
            $total += max(0, min(self::SKOR_MAKS, $s)) / self::SKOR_MAKS * $w;
            $bobot += $w;
        }

        return $bobot === 0 ? 0.0 : round($total / $bobot * 100, 2);
    }

    /** @param  array<string, int|string>  $kompetensi */
    public static function rataKompetensi(array $kompetensi): float
    {
        if ($kompetensi === []) {
            return 0.0;
        }

        $jumlah = array_sum(array_map(fn (int|string $s): int => max(0, min(self::SKOR_MAKS, (int) $s)), $kompetensi));

        return round($jumlah / count($kompetensi) / self::SKOR_MAKS * 100, 2);
    }

    public static function predikat(float $nilai): string
    {
        return match (true) {
            $nilai >= 91 => 'Amat Baik',
            $nilai >= 76 => 'Baik',
            $nilai >= 61 => 'Cukup',
            $nilai >= 51 => 'Sedang',
            default => 'Kurang',
        };
    }
}
