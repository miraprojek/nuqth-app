<?php

namespace App\Support\Akademik;

/**
 * Kalkulasi nilai murni (tanpa DB) agar mudah diuji (SPEC §19 "kalkulasi nilai").
 *
 * Nilai akhir = Σ(angka × bobot) ÷ Σ(bobot komponen yang sudah terisi), dibulatkan 2 desimal
 * (setengah ke atas). Komponen kosong tidak dihitung nol; `lengkap` = semua komponen berlaku terisi (D-055).
 */
final class HitungNilai
{
    /**
     * @param  array<int|string, float|int|string|null>  $angka  komponen => angka (null = kosong)
     * @param  array<int|string, int>  $bobot  komponen yang berlaku => bobot
     * @return array{akhir: float|null, lengkap: bool, terisi: int, wajib: int}
     */
    public static function akhir(array $angka, array $bobot): array
    {
        $jumlah = 0;    // dalam perseratus × bobot, agar bebas galat pecahan biner
        $pembagi = 0;
        $terisi = 0;

        foreach ($bobot as $komponen => $b) {
            $nilai = $angka[$komponen] ?? null;

            if ($nilai === null || $nilai === '' || $b <= 0) {
                continue;
            }

            $jumlah += (int) round(((float) $nilai) * 100) * $b;
            $pembagi += $b;
            $terisi++;
        }

        $wajib = count(array_filter($bobot, fn (int $b): bool => $b > 0));

        return [
            'akhir' => $pembagi === 0 ? null : self::bulat($jumlah / $pembagi / 100),
            'lengkap' => $wajib > 0 && $terisi === $wajib,
            'terisi' => $terisi,
            'wajib' => $wajib,
        ];
    }

    public static function bulat(float $nilai): float
    {
        return round($nilai + 1e-9, 2, PHP_ROUND_HALF_UP);
    }

    /**
     * Predikat pertama yang ambang `min`-nya terpenuhi (tabel diurutkan dari ambang tertinggi).
     *
     * @param  list<array{min: int|float, kode: string, label: string, label_arab?: string|null}>  $tabel
     * @return array{min: int|float, kode: string, label: string, label_arab?: string|null}|null
     */
    public static function predikat(?float $nilai, array $tabel): ?array
    {
        if ($nilai === null) {
            return null;
        }

        usort($tabel, fn (array $a, array $b): int => $b['min'] <=> $a['min']);

        foreach ($tabel as $baris) {
            if ($nilai >= (float) $baris['min']) {
                return $baris;
            }
        }

        return null;
    }

    /** null = belum bisa ditentukan (nilai kosong). */
    public static function tuntas(?float $nilai, int $kkm): ?bool
    {
        return $nilai === null ? null : $nilai >= $kkm;
    }

    /**
     * Nilai setelah remedial: nilai remedial dibatasi KKM, dan tidak pernah menurunkan nilai awal (D-056).
     */
    public static function setelahRemedial(float $awal, float $remedial, int $kkm): float
    {
        return self::bulat(max($awal, min($remedial, (float) $kkm)));
    }

    /**
     * Peringkat bersama (nilai sama → peringkat sama, berikutnya melompat), dari nilai tertinggi.
     *
     * @param  array<int|string, float|null>  $nilai
     * @return array<int|string, int|null>
     */
    public static function peringkat(array $nilai): array
    {
        $ada = array_filter($nilai, fn (?float $n): bool => $n !== null);
        arsort($ada);
        $hasil = array_fill_keys(array_keys($nilai), null);
        $urut = 0;
        $sebelum = null;
        $posisi = 0;

        foreach ($ada as $kunci => $n) {
            $urut++;

            if ($sebelum === null || abs($n - $sebelum) > 0.0001) {
                $posisi = $urut;
                $sebelum = $n;
            }

            $hasil[$kunci] = $posisi;
        }

        return $hasil;
    }
}
