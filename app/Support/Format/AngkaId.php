<?php

namespace App\Support\Format;

/** Angka tampilan format Indonesia dengan desimal tetap (75,10 · 66,7%), dipakai rapor, KHS, analitik, dan grafik SVG (D-172). */
final class AngkaId
{
    public static function nilai(?float $n, int $desimal = 2): string
    {
        return $n === null ? '–' : number_format($n, $desimal, ',', '.');
    }

    public static function persen(?float $n, int $desimal = 1): string
    {
        return $n === null ? '–' : self::nilai($n, $desimal).'%';
    }
}
