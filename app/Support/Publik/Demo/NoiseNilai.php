<?php

namespace App\Support\Publik\Demo;

/** Value noise 2D deterministik (benih) dengan interpolasi halus + fraktal berlapis, untuk tekstur aset demo. */
final class NoiseNilai
{
    /** @var array<int, float> */
    private array $kisi = [];

    public function __construct(private readonly int $benih) {}

    public function nilai(float $x, float $y): float
    {
        $xi = (int) floor($x);
        $yi = (int) floor($y);
        $tx = $x - $xi;
        $ty = $y - $yi;
        $sx = $tx * $tx * (3 - 2 * $tx);
        $sy = $ty * $ty * (3 - 2 * $ty);

        $a = $this->acak($xi, $yi);
        $b = $this->acak($xi + 1, $yi);
        $c = $this->acak($xi, $yi + 1);
        $d = $this->acak($xi + 1, $yi + 1);

        return ($a + ($b - $a) * $sx) + (($c + ($d - $c) * $sx) - ($a + ($b - $a) * $sx)) * $sy;
    }

    /** Jumlah oktaf ternormalisasi, hasil 0..1. */
    public function fraktal(float $x, float $y, int $oktaf = 4): float
    {
        $jumlah = 0.0;
        $amp = 1.0;
        $total = 0.0;
        $f = 1.0;

        for ($i = 0; $i < $oktaf; $i++) {
            $jumlah += $this->nilai($x * $f, $y * $f) * $amp;
            $total += $amp;
            $amp *= 0.5;
            $f *= 2.03;
        }

        return $jumlah / $total;
    }

    private function acak(int $x, int $y): float
    {
        $kunci = ($x * 73856093) ^ ($y * 19349663) ^ ($this->benih * 83492791);

        if (! isset($this->kisi[$kunci])) {
            $h = crc32((string) $kunci);
            $this->kisi[$kunci] = ($h % 10000) / 9999;
        }

        return $this->kisi[$kunci];
    }
}
