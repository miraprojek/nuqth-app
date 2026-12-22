<?php

namespace App\Support\Transkrip;

/** Hitungan transkrip (Tahap 12D-2, murni). Semester kosong dilewati, tidak pernah dihitung nol. */
final class HitungTranskrip
{
    /** @param array<int|string, float|int|null> $nilai */
    public static function rata(array $nilai): ?float
    {
        $isi = array_filter($nilai, fn (float|int|null $n): bool => $n !== null);

        return $isi === [] ? null : round(array_sum($isi) / count($isi), 2);
    }

    /** Nilai Akhir formal = bobot rapor + bobot ujian; mapel yang tidak diujikan memakai rata-rata rapor. */
    public static function nilaiAkhir(?float $rapor, ?float $ujian, int $bobotRapor = 60): ?float
    {
        if ($rapor === null || $ujian === null) {
            return $rapor;
        }

        return round(($bobotRapor * $rapor + (100 - $bobotRapor) * $ujian) / 100, 2);
    }

    /**
     * Gabungkan mapel antar-semester: cocok lewat mapel_id, lalu nama ternormalisasi (kode mapel bisa berganti antar-tahun).
     *
     * @param  array<int, list<array<string, mixed>>>  $semester  indeks semester → mapel snapshot rapor
     * @return list<array<string, mixed>> mapel terakhir + `nilai_semester` (indeks → nilai) + `mapel_ids`
     */
    public static function gabung(array $semester): array
    {
        $hasil = $id = $nama = [];
        ksort($semester);

        foreach ($semester as $indeks => $mapel) {
            foreach ($mapel as $m) {
                $n = self::kunci((string) $m['nama']);
                $mid = $m['mapel_id'] ?? null;
                $k = ($mid !== null ? $id[$mid] ?? null : null) ?? $nama[$n] ?? $n;
                $lama = $hasil[$k] ?? ['nilai_semester' => [], 'mapel_ids' => []];
                $nama[$n] = $k;

                if ($mid !== null) {
                    $id[$mid] = $k;
                    $lama['mapel_ids'] = array_values(array_unique([...$lama['mapel_ids'], (int) $mid]));
                }

                if (($m['nilai'] ?? null) !== null) {
                    $lama['nilai_semester'][$indeks] = (float) $m['nilai'];
                }

                $hasil[$k] = [...$m, 'nilai_semester' => $lama['nilai_semester'], 'mapel_ids' => $lama['mapel_ids']];
            }
        }

        return array_values(array_filter($hasil, fn (array $m): bool => $m['nilai_semester'] !== []));
    }

    private static function kunci(string $nama): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($nama));
    }
}
