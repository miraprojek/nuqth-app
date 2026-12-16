<?php

namespace App\Mutu\Indikator;

use App\Mutu\HasilIndikator;
use App\Mutu\KonteksRapor;

/**
 * Satu bidang Rapor Pondok (SPEC §8.2). Dipisah menjadi dua langkah agar rumusnya teruji tanpa basis data:
 * kumpulkan() membaca angka mentah dari DB, nilai() murni mengubah angka mentah menjadi skor 0–100.
 */
abstract class Indicator
{
    abstract public function key(): string;

    abstract public function label(): string;

    /** Penjelasan rumus singkat untuk pengguna. */
    abstract public function rumus(): string;

    /** Syarat data minimum dalam kalimat. */
    abstract public function syaratMinimum(): string;

    /** Nama menu tempat data ini diisi (halaman Kesiapan Data). */
    abstract public function menu(): string;

    /** URL menu tempat data diisi (null bila tidak ada halaman yang bisa dituju). */
    abstract public function tautan(): ?string;

    /** @return array<string, int|float> */
    abstract public function kumpulkan(KonteksRapor $konteks): array;

    /** @param  array<string, int|float>  $data */
    abstract public function nilai(array $data): HasilIndikator;

    public function hitung(KonteksRapor $konteks): HasilIndikator
    {
        return $this->nilai($this->kumpulkan($konteks));
    }

    /** @param  array<string, int|float>  $data */
    protected function hasil(?float $skor, bool $cukup, string $keterangan, string $kekurangan, array $data): HasilIndikator
    {
        $bulat = $skor === null ? null : (int) max(0, min(100, round($skor)));

        return new HasilIndikator($this->key(), $this->label(), $cukup ? $bulat : null, $cukup, $keterangan, $cukup ? '' : $kekurangan, $data);
    }

    /** @param  array<string, int|float>  $data */
    protected static function angka(array $data, string $kunci): float
    {
        return (float) ($data[$kunci] ?? 0);
    }

    /** Rata-rata skala 1–5 → 0–100. */
    protected static function skalaKePersen(float $rata): float
    {
        return ($rata - 1) / 4 * 100;
    }

    /** Format persen untuk kalimat. */
    protected static function persen(float $n): string
    {
        return number_format($n, 0, ',', '.').'%';
    }
}
