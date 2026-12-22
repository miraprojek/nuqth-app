<?php

namespace App\Support\Akademik;

use InvalidArgumentException;

/**
 * Rumus Kartu Hasil Studi rombel Pondok TMI (Tahap 12D-1, D-166):
 * Nilai Akhir = PH×b1 + NK×b2 + ASTS×b3 + ASAS×b4 (bobot persen, total 100), dua desimal.
 * Kolom kosong = 0 — kecuali NK tanpa data sama sekali (belum ada absensi harian & komponen kehadiran kosong):
 * NK tidak dinilai dan bobotnya dibagi ulang secara proporsional ke kolom lain (tidak memberi 100 gratis).
 */
final class HitungKhs
{
    public const KOLOM = ['ph', 'nk', 'asts', 'asas'];

    public const LABEL = ['ph' => 'Penilaian Harian & Tugas', 'nk' => 'Nilai Kehadiran', 'asts' => 'ASTS', 'asas' => 'ASAS'];

    public const SINGKAT = ['ph' => 'PH', 'nk' => 'NK', 'asts' => 'ASTS', 'asas' => 'ASAS'];

    public const BOBOT_BAWAAN = ['ph' => 20, 'nk' => 10, 'asts' => 30, 'asas' => 40];

    public const PEMETAAN_BAWAAN = ['ph' => ['harian', 'tugas'], 'nk' => ['kehadiran'], 'asts' => ['pts'], 'asas' => ['pas']];

    /**
     * @param  array<string, float|int|null>  $mentah  ph, nk, asts, asas (0–100; null = kosong)
     * @param  array<string, int>  $bobot
     * @return array{mentah: array<string, float|null>, bobot: array<string, int|float>, sumbangan: array<string, float>, akhir: float, nk_dinilai: bool}
     */
    public static function akhir(array $mentah, array $bobot): array
    {
        self::pastikanBobot($bobot);

        $nilai = [];

        foreach (self::KOLOM as $k) {
            $v = $mentah[$k] ?? null;

            if ($v !== null && ($v < 0 || $v > 100)) {
                throw new InvalidArgumentException("Nilai {$k} harus 0–100.");
            }

            $nilai[$k] = $v === null ? null : (float) $v;
        }

        $efektif = array_map('intval', $bobot);
        $nkDinilai = $nilai['nk'] !== null || $efektif['nk'] === 0;

        if (! $nkDinilai) {
            $sisa = 100 - $efektif['nk'];
            $efektif = ['nk' => 0] + array_map(fn (int $b): float => $sisa > 0 ? $b * 100 / $sisa : 0.0, array_diff_key($efektif, ['nk' => 0]));
        }

        $sumbangan = [];
        $total = 0.0;

        foreach (self::KOLOM as $k) {
            $s = round(($nilai[$k] ?? 0.0) * (float) $efektif[$k] / 100, 4);
            $sumbangan[$k] = round($s, 2);
            $total += $s;
        }

        return ['mentah' => $nilai, 'bobot' => $efektif, 'sumbangan' => $sumbangan, 'akhir' => HitungNilai::bulat($total), 'nk_dinilai' => $nkDinilai];
    }

    /** @param  array<string, mixed>  $bobot */
    public static function pastikanBobot(array $bobot): void
    {
        foreach (self::KOLOM as $k) {
            if (! isset($bobot[$k]) || ! is_numeric($bobot[$k]) || (int) $bobot[$k] < 0 || (int) $bobot[$k] > 100) {
                throw new InvalidArgumentException("Bobot {$k} wajib 0–100.");
            }
        }

        if (array_sum(array_map('intval', array_intersect_key($bobot, array_flip(self::KOLOM)))) !== 100) {
            throw new InvalidArgumentException('Total bobot KHS harus 100%.');
        }
    }

    /**
     * Rata-rata nilai yang terisi (PH dari harian + tugas, dst.); null bila semua kosong.
     *
     * @param  list<float|null>  $nilai
     */
    public static function rerata(array $nilai): ?float
    {
        $isi = array_values(array_filter($nilai, fn (?float $n): bool => $n !== null));

        return $isi === [] ? null : HitungNilai::bulat(array_sum($isi) / count($isi));
    }

    /** NK otomatis dari absensi harian: (hari tercatat − alpa) / hari tercatat × 100; null bila belum ada catatan. */
    public static function nilaiKehadiran(int $hariTercatat, int $alpa): ?float
    {
        if ($hariTercatat <= 0) {
            return null;
        }

        return HitungNilai::bulat(max(0, $hariTercatat - $alpa) * 100 / $hariTercatat);
    }
}
