<?php

namespace App\Support\Lisan;

/**
 * Penguji lisan otomatis per pos per hari (Tahap 12C-2, D-157): pengampu mata uji lebih dulu, sesama jenis kelamin
 * pos diutamakan, lalu beban terkecil. Satu orang hanya di satu pos per hari; orang pertama pos menjadi Ketua. Murni.
 */
final class PembagiPenguji
{
    /**
     * @param  list<array{pos: int, tanggal: string, mapel_id: int, jk: string, butuh: int, tetap: list<int>}>  $kebutuhan
     * @param  array<int, array{jk: string|null, mapel: list<int>}>  $calon  pegawai_id → data
     * @param  array<string, list<int>>  $sibuk  tanggal → pegawai yang sudah bertugas di pos lain hari itu
     * @return list<array{pos: int, tanggal: string, pegawai_id: int, ketua: bool}>
     */
    public static function bagi(array $kebutuhan, array $calon, array $sibuk = []): array
    {
        $beban = array_fill_keys(array_keys($calon), 0);
        $hasil = [];

        // Pos dengan calon pengampu paling sedikit diisi lebih dulu.
        usort($kebutuhan, fn (array $a, array $b): int => [self::pengampu($a, $calon), $a['tanggal'], $a['pos']] <=> [self::pengampu($b, $calon), $b['tanggal'], $b['pos']]);

        foreach ($kebutuhan as $k) {
            foreach ($k['tetap'] as $id) {
                $sibuk[$k['tanggal']][] = $id;
                $beban[$id] = ($beban[$id] ?? 0) + 1;
            }
        }

        // Bergiliran per kursi: setiap pos mendapat ketuanya dulu sebelum ada pos yang mendapat anggota.
        $isi = array_map(fn (array $k): int => count($k['tetap']), $kebutuhan);

        for ($kursi = 0, $maks = max([0, ...array_column($kebutuhan, 'butuh')]); $kursi < $maks; $kursi++) {
            foreach ($kebutuhan as $i => $k) {
                if ($isi[$i] > $kursi || $isi[$i] >= $k['butuh']) {
                    continue;
                }

                $pilih = null;
                $skor = null;

                foreach ($calon as $id => $c) {
                    if (in_array($id, $sibuk[$k['tanggal']] ?? [], true)) {
                        continue;
                    }

                    $s = [in_array($k['mapel_id'], $c['mapel'], true) ? 0 : 1, $c['jk'] === $k['jk'] ? 0 : 1, $beban[$id], $id];

                    if ($skor === null || $s < $skor) {
                        [$pilih, $skor] = [$id, $s];
                    }
                }

                if ($pilih === null) {
                    continue;
                }

                $hasil[] = ['pos' => $k['pos'], 'tanggal' => $k['tanggal'], 'pegawai_id' => $pilih, 'ketua' => $isi[$i] === 0];
                $sibuk[$k['tanggal']][] = $pilih;
                $beban[$pilih]++;
                $isi[$i]++;
            }
        }

        return $hasil;
    }

    /**
     * @param  array{mapel_id: int}  $k
     * @param  array<int, array{jk: string|null, mapel: list<int>}>  $calon
     */
    private static function pengampu(array $k, array $calon): int
    {
        return count(array_filter($calon, fn (array $c): bool => in_array($k['mapel_id'], $c['mapel'], true)));
    }
}
