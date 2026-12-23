<?php

namespace App\Support\Potensi;

/** PRNG mulberry32 ber-seed, identik dengan versi JavaScript aplikasi KM lama, agar hasil pengelompokan bisa diulang. */
final class Mulberry32
{
    private const MASK = 0xFFFFFFFF;

    private int $a;

    public function __construct(int $seed)
    {
        $this->a = $seed & self::MASK;
    }

    /** Bilangan acak [0, 1). */
    public function acak(): float
    {
        $a = $this->a = ($this->a + 0x6D2B79F5) & self::MASK;
        $t = self::imul($a ^ ($a >> 15), 1 | $a);
        $t = (($t + self::imul($t ^ ($t >> 7), 61 | $t)) & self::MASK) ^ $t;

        return (($t ^ ($t >> 14)) & self::MASK) / 4294967296;
    }

    /** Bilangan bulat acak 0..$n−1. */
    public function indeks(int $n): int
    {
        return (int) floor($this->acak() * $n);
    }

    /**
     * Acak urutan (Fisher–Yates).
     *
     * @template T
     *
     * @param  list<T>  $daftar
     * @return list<T>
     */
    public function kocok(array $daftar): array
    {
        for ($i = count($daftar) - 1; $i > 0; $i--) {
            $j = $this->indeks($i + 1);
            [$daftar[$i], $daftar[$j]] = [$daftar[$j], $daftar[$i]];
        }

        return array_values($daftar);
    }

    /** `Math.imul` 32-bit; dipecah dua agar tidak melewati bilangan bulat 64-bit PHP. */
    private static function imul(int $a, int $b): int
    {
        return (((($a >> 16) * $b & 0xFFFF) << 16) + ($a & 0xFFFF) * $b) & self::MASK;
    }
}
