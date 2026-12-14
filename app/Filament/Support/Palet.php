<?php

namespace App\Filament\Support;

use Filament\Support\Colors\Color;

/**
 * Palet warna panel yang dipatok ke token SPEC §15A.7.
 *
 * Color::hex() di Filament hanya mengambil hue lalu memakai lightness baku, sehingga shade 600
 * (warna tombol primer) menjadi toska terang dan teksnya berganti gelap. Palet ini mematok
 * 600 = Deep Toska #006D63 (teks putih 6,4:1), 700 = hover #00574F, 950 = tinta #0B2824.
 * Shade 500 dipilih #007F73 agar hover bawaan Filament (satu tingkat lebih terang) tetap ≥ 4,5:1.
 */
final class Palet
{
    /** @var array<int, string> */
    public const TOSKA = [
        50 => '#F0FAF8',
        100 => '#E5F6F4',
        200 => '#C2E9E4',
        300 => '#8CD3C9',
        400 => '#14A094',
        500 => '#007F73',
        600 => '#006D63',
        700 => '#00574F',
        800 => '#00463F',
        900 => '#003B35',
        950 => '#0B2824',
    ];

    /**
     * @return array<int, string>
     */
    public static function toska(): array
    {
        return array_map(fn (string $hex): string => Color::convertToOklch($hex), self::TOSKA);
    }
}
