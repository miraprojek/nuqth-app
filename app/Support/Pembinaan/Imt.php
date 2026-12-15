<?php

namespace App\Support\Pembinaan;

/**
 * Indeks Massa Tubuh (SPEC §6.7 UKS). Kategori memakai ambang Kemenkes untuk dewasa sebagai penapisan
 * indikatif; untuk santri < 18 tahun petugas tetap merujuk grafik IMT/U (dicatat di panduan UKS).
 */
final class Imt
{
    public static function hitung(?float $tinggiCm, ?float $beratKg): ?float
    {
        if ($tinggiCm === null || $beratKg === null || $tinggiCm <= 0 || $beratKg <= 0) {
            return null;
        }

        $m = $tinggiCm / 100;

        return round($beratKg / ($m * $m), 1);
    }

    public static function kategori(?float $imt): ?string
    {
        return match (true) {
            $imt === null => null,
            $imt < 17.0 => 'sangat_kurus',
            $imt < 18.5 => 'kurus',
            $imt <= 25.0 => 'normal',
            $imt <= 27.0 => 'gemuk',
            default => 'obesitas',
        };
    }

    public static function label(?string $kategori): string
    {
        return match ($kategori) {
            'sangat_kurus' => 'Sangat kurus',
            'kurus' => 'Kurus',
            'normal' => 'Normal',
            'gemuk' => 'Gemuk',
            'obesitas' => 'Obesitas',
            default => '—',
        };
    }

    /** ok|warn|danger untuk lampu lalu lintas. */
    public static function lampu(?string $kategori): string
    {
        return match ($kategori) {
            'normal' => 'ok',
            'kurus', 'gemuk' => 'warn',
            'sangat_kurus', 'obesitas' => 'danger',
            default => 'netral',
        };
    }
}
