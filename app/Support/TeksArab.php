<?php

namespace App\Support;

/**
 * Pemecah teks campuran Latin–Arab (Fase 12, D-131) agar segmen Arab dapat dirender `dir="rtl" lang="ar"` dengan
 * font Amiri dan line-height 2.0 (CLAUDE.md). Baris yang hampir seluruhnya Arab ditandai `arab: true` (paragraf RTL);
 * baris campuran dipecah menjadi potongan inline.
 */
final class TeksArab
{
    private const POLA = '/([\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{08A0}-\x{08FF}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}][\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{08A0}-\x{08FF}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}\s\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}﴾﴿،؛؟]*)/u';

    public static function adaArab(string $teks): bool
    {
        return preg_match('/[\x{0600}-\x{06FF}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]/u', $teks) === 1;
    }

    /**
     * @return list<array{arab: bool, bagian: list<array{arab: bool, teks: string}>}> satu entri per baris
     */
    public static function segmen(string $teks): array
    {
        $hasil = [];

        foreach (preg_split('/\R/u', trim($teks)) ?: [] as $baris) {
            if (trim($baris) === '') {
                $hasil[] = ['arab' => false, 'bagian' => []];

                continue;
            }

            $bagian = [];
            foreach (preg_split(self::POLA, $baris, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $p) {
                $arab = self::adaArab($p) && preg_match(self::POLA, $p, $m) === 1 && $m[0] === $p;
                $bagian[] = ['arab' => $arab, 'teks' => $arab ? trim($p) : $p];
            }

            $latin = array_sum(array_map(fn (array $b): int => $b['arab'] ? 0 : mb_strlen(trim((string) preg_replace('/[\p{P}\s]+/u', '', $b['teks']))), $bagian));
            $hasil[] = ['arab' => $latin === 0 && $bagian !== [], 'bagian' => $bagian];
        }

        return $hasil;
    }
}
