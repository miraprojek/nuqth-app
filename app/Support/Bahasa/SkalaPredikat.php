<?php

namespace App\Support\Bahasa;

use App\Models\PengaturanRapor;
use App\Support\Akademik\HitungNilai;

/**
 * Skala predikat tiga bahasa + bobot poin (GPA 4.00–0.00) untuk rapor Pondok TMI (Tahap 12D-1, D-166).
 * Batas & kode huruf tetap dari tabel predikat unit (PengaturanRapor); label & poin dari skala tetap ini menurut huruf.
 */
final class SkalaPredikat
{
    public const SKALA = [
        'A' => ['id' => 'Sangat Baik', 'ar' => 'ممتاز', 'en' => 'Excellent', 'poin' => 4.0],
        'B' => ['id' => 'Baik', 'ar' => 'جيد جدا', 'en' => 'Very Good', 'poin' => 3.0],
        'C' => ['id' => 'Cukup', 'ar' => 'جيد', 'en' => 'Good', 'poin' => 2.0],
        'D' => ['id' => 'Kurang', 'ar' => 'مقبول', 'en' => 'Poor', 'poin' => 1.0],
        'E' => ['id' => 'Sangat Kurang', 'ar' => 'راسب', 'en' => 'Fail', 'poin' => 0.0],
    ];

    /**
     * @param  list<array<string, mixed>>|null  $tabel  tabel predikat unit; null = bawaan
     * @return array{huruf: string, id: string, ar: string, en: string, poin: float, min: float}|null
     */
    public static function untuk(?float $nilai, ?array $tabel = null): ?array
    {
        $baris = HitungNilai::predikat($nilai, $tabel ?? PengaturanRapor::PREDIKAT_BAWAAN);

        if ($baris === null) {
            return null;
        }

        $huruf = (string) $baris['kode'];
        $skala = self::SKALA[$huruf] ?? null;

        return [
            'huruf' => $huruf,
            'id' => $skala['id'] ?? (string) $baris['label'],
            'ar' => $skala['ar'] ?? (string) ($baris['label_arab'] ?? ''),
            'en' => $skala['en'] ?? $huruf,
            'poin' => $skala['poin'] ?? 0.0,
            'min' => (float) $baris['min'],
        ];
    }

    /**
     * IPK semester = rata-rata poin, 2 desimal (contoh rapor: 2,52).
     *
     * @param  list<float|null>  $nilai
     * @param  list<array<string, mixed>>|null  $tabel
     */
    public static function ips(array $nilai, ?array $tabel = null): ?float
    {
        $poin = array_values(array_filter(array_map(fn (?float $n): ?float => self::untuk($n, $tabel)['poin'] ?? null, $nilai), fn (?float $p): bool => $p !== null));

        return $poin === [] ? null : round(array_sum($poin) / count($poin), 2);
    }

    /**
     * Legenda skala untuk halaman rapor Inggris/Arab.
     *
     * @param  list<array<string, mixed>>|null  $tabel
     * @return list<array{huruf: string, id: string, ar: string, en: string, poin: float, min: float, maks: float}>
     */
    public static function legenda(?array $tabel = null): array
    {
        $tabel ??= PengaturanRapor::PREDIKAT_BAWAAN;
        usort($tabel, fn (array $a, array $b): int => $b['min'] <=> $a['min']);
        $hasil = [];
        $atas = 100.0;

        foreach ($tabel as $baris) {
            $p = self::untuk((float) $baris['min'], $tabel);

            if ($p !== null) {
                $hasil[] = [...$p, 'maks' => $atas];
                $atas = (float) $baris['min'] - 0.01;
            }
        }

        return $hasil;
    }
}
