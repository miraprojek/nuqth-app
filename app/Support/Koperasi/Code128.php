<?php

namespace App\Support\Koperasi;

/**
 * Barcode Code128 himpunan B sebagai SVG untuk label produk.
 * shortcut: hanya himpunan B, ganti ke campuran B/C bila label angka panjang (> 20 digit) sulit dipindai.
 */
final class Code128
{
    private const MULAI_B = 104;

    private const BERHENTI = '2331112';

    /** Lebar batang/spasi berselang-seling untuk nilai 0–105. */
    private const POLA = ['212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213', '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221',
        '223211', '221132', '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211', '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113',
        '132311', '211313', '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331', '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113',
        '312311', '332111', '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214', '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111',
        '241112', '134111', '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141', '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113',
        '411311', '113141', '114131', '311141', '411131', '211412', '211214', '211232'];

    /**
     * Nilai simbol: mulai, isi, angka periksa. Null bila teks kosong atau memuat karakter di luar ASCII cetak.
     *
     * @return list<int>|null
     */
    public static function nilai(string $teks): ?array
    {
        if (preg_match('/^[\x20-\x7E]+$/', $teks) !== 1) {
            return null;
        }

        $nilai = [self::MULAI_B];
        $jumlah = self::MULAI_B;

        foreach (str_split($teks) as $i => $huruf) {
            $n = ord($huruf) - 32;
            $nilai[] = $n;
            $jumlah += ($i + 1) * $n;
        }

        return [...$nilai, $jumlah % 103];
    }

    /** SVG dengan zona tenang 10 modul di kiri dan kanan. */
    public static function svg(string $teks, int $tinggi = 40): ?string
    {
        $nilai = self::nilai($teks);

        if ($nilai === null) {
            return null;
        }

        $x = 10;
        $jalur = '';

        foreach (str_split(implode('', array_map(fn (int $n): string => self::POLA[$n], $nilai)).self::BERHENTI) as $i => $lebar) {
            if ($i % 2 === 0) {
                $jalur .= "M{$x} 0h{$lebar}v{$tinggi}h-{$lebar}z";
            }

            $x += (int) $lebar;
        }

        $x += 10;

        return "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 {$x} {$tinggi}\" preserveAspectRatio=\"none\" shape-rendering=\"crispEdges\" aria-hidden=\"true\"><path d=\"{$jalur}\" fill=\"#000\"/></svg>";
    }
}
