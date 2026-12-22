<?php

namespace App\Support\Lisan;

/**
 * Kelompok ujian lisan merata (Tahap 12C-2, D-157): per jenis kelamin, peserta diurutkan per kelas lalu dibagikan
 * bergiliran, sehingga ukuran kelompok dan jumlah per kelas di tiap kelompok berselisih paling banyak 1. Murni.
 */
final class PembagiKelompok
{
    /**
     * @param  list<array{id: int, kelas_id: int, jk: string}>  $peserta  urutan masukan = urutan absen
     * @return array<string, list<list<int>>> jk → daftar kelompok berisi id peserta
     */
    public static function bagi(array $peserta, int $ukuran): array
    {
        $ukuran = max(1, $ukuran);
        $hasil = [];
        $perJk = [];

        foreach ($peserta as $i => $p) {
            $perJk[$p['jk']][] = [...$p, 'i' => $i];
        }

        ksort($perJk);

        foreach ($perJk as $jk => $daftar) {
            usort($daftar, fn (array $a, array $b): int => [$a['kelas_id'], $a['i']] <=> [$b['kelas_id'], $b['i']]);
            $k = (int) ceil(count($daftar) / $ukuran);
            $kelompok = array_fill(0, $k, []);

            foreach ($daftar as $i => $p) {
                $kelompok[$i % $k][] = $p['id'];
            }

            $hasil[$jk] = $kelompok;
        }

        return $hasil;
    }
}
