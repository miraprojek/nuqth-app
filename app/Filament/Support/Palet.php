<?php

namespace App\Filament\Support;

use Filament\Support\Colors\Color;

/**
 * Palet warna panel yang dipatok ke token SPEC §15A.7 (senada nuqth.id, D-252).
 *
 * Color::hex() di Filament hanya mengambil hue lalu memakai lightness baku, sehingga shade 600
 * (warna tombol primer) tidak sama dengan token. Palet ini mematok 600 = Emerald Teal #0D5C58 (ivory 7,4:1),
 * 700 = hover #004D40, 950 = Midnight Teal #062B28. Shade 500 #126B66 tetap ≥ 4,5:1 (6,3:1) untuk hover bawaan Filament.
 * Netral = krem hangat (50–300) menuju teal redup (400–950), sama dengan token; 500 #5C6F6A ≥ 4,5:1 di kanvas #FAF9F6,
 * 950 = Midnight Teal #062B28 (menggantikan Color::Slate).
 */
final class Palet
{
    /** @var array<int, string> */
    public const ZAMRUD = [
        50 => '#F1F7F5',
        100 => '#E3EFEC',
        200 => '#C2DDD8',
        300 => '#8DC0B9',
        400 => '#3F9A91',
        500 => '#126B66',
        600 => '#0D5C58',
        700 => '#004D40',
        800 => '#053E38',
        900 => '#053430',
        950 => '#062B28',
    ];

    /** @var array<int, string> */
    public const NETRAL = [
        50 => '#F5F3EC',
        100 => '#EFEBE0',
        200 => '#E7E1D3',
        300 => '#CFC6B1',
        400 => '#8E9C96',
        500 => '#5C6F6A',
        600 => '#4F635F',
        700 => '#31504B',
        800 => '#1A3D39',
        900 => '#0E332F',
        950 => '#062B28',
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
