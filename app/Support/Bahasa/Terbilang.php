<?php

namespace App\Support\Bahasa;

/** Terbilang bahasa Indonesia untuk kolom "Huruf" rapor (Tahap 12D-1): 85 → "Delapan Puluh Lima", 79.72 → "Tujuh Puluh Sembilan Koma Tujuh Dua". */
final class Terbilang
{
    private const SATUAN = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

    private const DIGIT = ['nol', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan'];

    /** @param  int  $desimal  jumlah angka di belakang koma yang dieja (0 = bulat) */
    public static function dari(int|float|string|null $angka, int $desimal = 0, bool $kapital = true): string
    {
        if ($angka === null || $angka === '') {
            return '';
        }

        $teks = number_format(abs((float) $angka), $desimal, '.', '');
        [$bulat, $pecahan] = array_pad(explode('.', $teks), 2, '');
        $hasil = (int) $bulat === 0 ? 'nol' : self::eja((int) $bulat);

        if ($desimal > 0 && $pecahan !== '' && (int) $pecahan !== 0) {
            $hasil .= ' koma '.implode(' ', array_map(fn (string $d): string => self::DIGIT[(int) $d], str_split(rtrim($pecahan, '0'))));
        }

        if ((float) $angka < 0) {
            $hasil = 'minus '.$hasil;
        }

        return $kapital ? ucwords($hasil) : $hasil;
    }

    private static function eja(int $n): string
    {
        return trim(match (true) {
            $n < 12 => self::SATUAN[$n],
            $n < 20 => self::eja($n - 10).' belas',
            $n < 100 => self::eja(intdiv($n, 10)).' puluh '.self::eja($n % 10),
            $n < 200 => 'seratus '.self::eja($n - 100),
            $n < 1000 => self::eja(intdiv($n, 100)).' ratus '.self::eja($n % 100),
            $n < 2000 => 'seribu '.self::eja($n - 1000),
            $n < 1_000_000 => self::eja(intdiv($n, 1000)).' ribu '.self::eja($n % 1000),
            $n < 1_000_000_000 => self::eja(intdiv($n, 1_000_000)).' juta '.self::eja($n % 1_000_000),
            default => self::eja(intdiv($n, 1_000_000_000)).' miliar '.self::eja($n % 1_000_000_000),
        });
    }
}
