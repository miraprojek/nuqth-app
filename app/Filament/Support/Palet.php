<?php

namespace App\Filament\Support;

use Filament\Support\Colors\Color;

/**
 * Palet warna panel yang dipatok ke token SPEC v1.3 §15A.7 ("Light Fintech Zamrud, Obsidian & Kuningan", D-110).
 *
 * Color::hex() di Filament hanya mengambil hue lalu memakai lightness baku, sehingga shade 600
 * (warna tombol primer) tidak sama dengan token. Palet ini mematok 600 = Zamrud #0B5D4B (teks putih 7,8:1),
 * 700 = hover #084839, 950 = tinta #0E1A16. Shade 500 #0F7058 tetap ≥ 4,5:1 (6,0:1) untuk hover bawaan Filament.
 * Netral = abu kehijauan yang sama dengan sub-kartu/garis/teks redup token; 500 #617069 ≥ 4,5:1 di kanvas #F3F5F4,
 * 950 = Obsidian #161A19 (menggantikan Color::Slate).
 */
final class Palet
{
    /** @var array<int, string> */
    public const ZAMRUD = [
        50 => '#F1F8F5',
        100 => '#E3F1EC',
        200 => '#C3E2D7',
        300 => '#8FCBB7',
        400 => '#3CA98A',
        500 => '#0F7058',
        600 => '#0B5D4B',
        700 => '#084839',
        800 => '#06382D',
        900 => '#052B23',
        950 => '#0E1A16',
    ];

    /** @var array<int, string> */
    public const NETRAL = [
        50 => '#F6F8F7',
        100 => '#EEF2F0',
        200 => '#E2E8E5',
        300 => '#CBD5D0',
        400 => '#93A39C',
        500 => '#617069',
        600 => '#5A6863',
        700 => '#3A4843',
        800 => '#26322E',
        900 => '#1B2120',
        950 => '#161A19',
    ];

    /**
     * @return array<int, string>
     */
    public static function zamrud(): array
    {
        return self::oklch(self::ZAMRUD);
    }

    /**
     * @return array<int, string>
     */
    public static function netral(): array
    {
        return self::oklch(self::NETRAL);
    }

    /**
     * @param  array<int, string>  $skala
     * @return array<int, string>
     */
    private static function oklch(array $skala): array
    {
        return array_map(fn (string $hex): string => Color::convertToOklch($hex), $skala);
    }
}
