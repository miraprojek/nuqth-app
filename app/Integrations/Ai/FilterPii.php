<?php

namespace App\Integrations\Ai;

/**
 * Penyaring data pribadi sebelum teks dikirim ke penyedia AI (SPEC §6.12, §14): NIK, nomor HP, email, NIS/NISN,
 * dan nama yang diketahui diganti alias [ORANG_1], [NIK_1] … ; alias dikembalikan pada jawaban.
 */
final class FilterPii
{
    /** @var array<string, string> alias → asli */
    private array $peta = [];

    /** @var array<string, int> */
    private array $hitung = [];

    /** @param  list<string>  $nama  nama orang yang diketahui (pelapor, santri terkait) */
    public function samarkan(string $teks, array $nama = []): string
    {
        $pola = [
            'EMAIL' => '/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/',
            'NIK' => '/\b\d{16}\b/',
            'HP' => '/(?:\+?62|0)8[\d\s-]{7,14}\d/',
            'NIS' => '/\b(?:NIS|NISN)\s*[:.]?\s*\d{4,12}\b/i',
        ];

        foreach ($pola as $jenis => $regex) {
            $teks = (string) preg_replace_callback($regex, fn (array $m): string => $this->alias($jenis, $m[0]), $teks);
        }

        usort($nama, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        foreach (array_filter(array_unique($nama), fn (string $n): bool => mb_strlen(trim($n)) >= 3) as $n) {
            $teks = (string) preg_replace_callback('/'.preg_quote(trim($n), '/').'/iu', fn (array $m): string => $this->alias('ORANG', $m[0]), $teks);
        }

        return $teks;
    }

    public function pulihkan(string $teks): string
    {
        return strtr($teks, $this->peta);
    }

    public function ada(): bool
    {
        return $this->peta !== [];
    }

    private function alias(string $jenis, string $asli): string
    {
        $ada = array_search($asli, $this->peta, true);

        if (is_string($ada)) {
            return $ada;
        }

        $this->hitung[$jenis] = ($this->hitung[$jenis] ?? 0) + 1;
        $alias = "[{$jenis}_{$this->hitung[$jenis]}]";
        $this->peta[$alias] = $asli;

        return $alias;
    }
}
