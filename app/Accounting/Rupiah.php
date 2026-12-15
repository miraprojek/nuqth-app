<?php

namespace App\Accounting;

/**
 * Format rupiah bulat: 1250000 → "Rp1.250.000"; negatif → "−Rp1.250.000" (SPEC §15A, uang = integer).
 */
final class Rupiah
{
    public static function format(int $jumlah): string
    {
        $teks = 'Rp'.number_format(abs($jumlah), 0, ',', '.');

        return $jumlah < 0 ? '−'.$teks : $teks;
    }

    /** Angka saja (tanpa "Rp") untuk kolom tabel: 1.250.000; negatif dalam kurung. */
    public static function angka(int $jumlah): string
    {
        $teks = number_format(abs($jumlah), 0, ',', '.');

        return $jumlah < 0 ? '('.$teks.')' : $teks;
    }

    /** Terbilang bahasa Indonesia untuk kwitansi: 1250000 → "satu juta dua ratus lima puluh ribu rupiah". */
    public static function terbilang(int $jumlah): string
    {
        if ($jumlah === 0) {
            return 'nol rupiah';
        }

        return trim((string) preg_replace('/\s+/', ' ', self::eja(abs($jumlah)))).' rupiah';
    }

    private static function eja(int $n): string
    {
        $satuan = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

        return match (true) {
            $n < 12 => ' '.$satuan[$n],
            $n < 20 => self::eja($n - 10).' belas',
            $n < 100 => self::eja(intdiv($n, 10)).' puluh'.self::eja($n % 10),
            $n < 200 => ' seratus'.self::eja($n - 100),
            $n < 1000 => self::eja(intdiv($n, 100)).' ratus'.self::eja($n % 100),
            $n < 2000 => ' seribu'.self::eja($n - 1000),
            $n < 1_000_000 => self::eja(intdiv($n, 1000)).' ribu'.self::eja($n % 1000),
            $n < 1_000_000_000 => self::eja(intdiv($n, 1_000_000)).' juta'.self::eja($n % 1_000_000),
            $n < 1_000_000_000_000 => self::eja(intdiv($n, 1_000_000_000)).' miliar'.self::eja($n % 1_000_000_000),
            default => self::eja(intdiv($n, 1_000_000_000_000)).' triliun'.self::eja($n % 1_000_000_000_000),
        };
    }
}
