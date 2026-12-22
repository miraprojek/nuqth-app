<?php

namespace App\Support\Lisan;

/**
 * Rotasi Latin square ujian lisan (Tahap 12C-2, D-157). Untuk P pos dan K kelompok: N = max(P, K) putaran; pada
 * putaran t, kelompok g menempati pos (g + t) mod N, dan indeks ≥ P berarti istirahat. Tiap kelompok menempuh tiap
 * pos tepat sekali dan tidak pernah berada di dua tempat. Murni.
 */
final class RotasiLisan
{
    /**
     * @return list<array{putaran: int, pos: int, kelompok: int}>
     */
    public static function susun(int $pos, int $kelompok): array
    {
        $n = max($pos, $kelompok);
        $hasil = [];

        for ($t = 0; $t < $n; $t++) {
            for ($g = 0; $g < $kelompok; $g++) {
                $p = ($g + $t) % $n;

                if ($p < $pos) {
                    $hasil[] = ['putaran' => $t, 'pos' => $p, 'kelompok' => $g];
                }
            }
        }

        return $hasil;
    }

    /**
     * Slot (hari × sesi) untuk N putaran: hari yang dibutuhkan disebar merata di antara hari tersedia,
     * sehingga hari lebih menjadi hari kosong di sela-sela.
     *
     * @param  list<string>  $hari
     * @return list<array{tanggal: string, sesi_ke: int}>|null null bila slot tidak cukup
     */
    public static function slot(int $putaran, array $hari, int $sesiPerHari): ?array
    {
        $sesiPerHari = max(1, $sesiPerHari);
        $perlu = (int) ceil($putaran / $sesiPerHari);

        if ($putaran === 0) {
            return [];
        }

        if ($perlu > count($hari)) {
            return null;
        }

        $slot = [];

        for ($d = 0; $d < $perlu; $d++) {
            $tanggal = $hari[intdiv($d * count($hari), $perlu)];

            for ($s = 1; $s <= $sesiPerHari && count($slot) < $putaran; $s++) {
                $slot[] = ['tanggal' => $tanggal, 'sesi_ke' => $s];
            }
        }

        return $slot;
    }
}
