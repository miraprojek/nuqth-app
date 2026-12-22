<?php

namespace App\Support\Ujian;

/**
 * Fair-Load pengawas (Tahap 12C-2, D-152): murni dan deterministik.
 *
 * - Sesi dengan calon sah paling sedikit diisi lebih dulu.
 * - Penyaring keras: tidak sibuk pada jam itu (CBT, event lain, penguji lisan), belum bertugas di sesi itu, bukan
 *   pengampu mapel yang diuji di ruang itu, dan di bawah batas sesi harian.
 * - Pilih beban total terkecil, lalu beban hari itu terkecil, lalu id. Tugas ruang berbobot 2, cadangan 1.
 *
 * @phpstan-type Slot array{kunci: string, tanggal: string, mulai: int, selesai: int, ruang: list<array{id: int, perlu: int, hindari: list<int>}>, cadangan: int}
 * @phpstan-type Tugas array{slot: string, ruang: int|null, pegawai: int}
 */
final class PembagiPengawas
{
    /**
     * @param  list<Slot>  $slot  mulai/selesai = cap waktu Unix
     * @param  list<int>  $calon  pegawai yang boleh mengawas
     * @param  array<int, list<array{0: int, 1: int}>>  $sibuk  pegawai → interval [mulai, selesai) di luar event ini
     * @param  list<Tugas>  $tetap  tugas terkunci yang dipertahankan (dihitung bebannya)
     * @return array{tugas: list<Tugas>, kurang: list<string>}
     */
    public function bagi(array $slot, array $calon, array $sibuk, array $tetap = [], int $maksSesiHari = 2): array
    {
        $beban = array_fill_keys($calon, 0);
        $harian = [];
        $dipakai = [];
        $perSlot = array_column($slot, null, 'kunci');

        foreach ($tetap as $t) {
            $tgl = $perSlot[$t['slot']]['tanggal'] ?? '';
            $beban[$t['pegawai']] = ($beban[$t['pegawai']] ?? 0) + ($t['ruang'] === null ? 1 : 2);
            $harian[$t['pegawai']][$tgl] = ($harian[$t['pegawai']][$tgl] ?? 0) + 1;
            $dipakai[$t['slot']][$t['pegawai']] = true;
        }

        // Bukan arrow fn: harus melihat $dipakai & $harian terbaru (by reference).
        $sah = function (int $p, array $s, array $hindari) use (&$dipakai, &$harian, $sibuk, $maksSesiHari): bool {
            return ! isset($dipakai[$s['kunci']][$p])
                && ! in_array($p, $hindari, true)
                && ($harian[$p][$s['tanggal']] ?? 0) < $maksSesiHari
                && array_filter($sibuk[$p] ?? [], fn (array $i): bool => $i[0] < $s['selesai'] && $s['mulai'] < $i[1]) === [];
        };

        // Kebutuhan dipecah per kursi pengawas; urut: calon sah paling sedikit, lalu kunci slot.
        $butuh = [];

        foreach ($slot as $s) {
            $terisi = [];

            foreach ($tetap as $t) {
                if ($t['slot'] === $s['kunci']) {
                    $terisi[$t['ruang'] ?? 0] = ($terisi[$t['ruang'] ?? 0] ?? 0) + 1;
                }
            }

            foreach ($s['ruang'] as $r) {
                for ($i = $terisi[$r['id']] ?? 0; $i < $r['perlu']; $i++) {
                    $butuh[] = ['slot' => $s, 'ruang' => $r['id'], 'hindari' => $r['hindari']];
                }
            }

            for ($i = $terisi[0] ?? 0; $i < $s['cadangan']; $i++) {
                $butuh[] = ['slot' => $s, 'ruang' => null, 'hindari' => []];
            }
        }

        $hasil = [];
        $kurang = [];

        while ($butuh !== []) {
            usort($butuh, function (array $a, array $b) use ($calon, $sah): int {
                $na = count(array_filter($calon, fn (int $p): bool => $sah($p, $a['slot'], $a['hindari'])));
                $nb = count(array_filter($calon, fn (int $p): bool => $sah($p, $b['slot'], $b['hindari'])));

                return [$a['ruang'] === null ? 1 : 0, $na, $a['slot']['kunci'], $a['ruang'] ?? 0] <=> [$b['ruang'] === null ? 1 : 0, $nb, $b['slot']['kunci'], $b['ruang'] ?? 0];
            });
            $b = array_shift($butuh);
            $s = $b['slot'];
            $pilih = null;

            foreach ($calon as $p) {
                if (! $sah($p, $s, $b['hindari'])) {
                    continue;
                }

                $skor = [$beban[$p], $harian[$p][$s['tanggal']] ?? 0, $p];

                if ($pilih === null || $skor < $pilih) {
                    $pilih = $skor;
                }
            }

            if ($pilih === null) {
                $kurang[] = $s['kunci'].($b['ruang'] === null ? '|cadangan' : '|'.$b['ruang']);

                continue;
            }

            $p = $pilih[2];
            $hasil[] = ['slot' => $s['kunci'], 'ruang' => $b['ruang'], 'pegawai' => $p];
            $beban[$p] += $b['ruang'] === null ? 1 : 2;
            $harian[$p][$s['tanggal']] = ($harian[$p][$s['tanggal']] ?? 0) + 1;
            $dipakai[$s['kunci']][$p] = true;
        }

        return ['tugas' => $hasil, 'kurang' => $kurang];
    }

    /**
     * Selisih beban tertinggi dan terendah (ruang = 2, cadangan = 1) di antara calon.
     *
     * @param  list<Tugas>  $tugas
     * @param  list<int>  $calon
     */
    public static function selisih(array $tugas, array $calon): int
    {
        $beban = array_fill_keys($calon, 0);

        foreach ($tugas as $t) {
            $beban[$t['pegawai']] = ($beban[$t['pegawai']] ?? 0) + ($t['ruang'] === null ? 1 : 2);
        }

        return $beban === [] ? 0 : max($beban) - min($beban);
    }
}
