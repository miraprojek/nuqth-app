<?php

namespace App\Support\Potensi;

/**
 * Pembagian kelompok belajar dari profil KM (SPEK-ANALISIS-POTENSI §A8): murni dan deterministik untuk seed yang sama.
 *
 * @phpstan-type Siswa array{id: int, jk: string, persen: array<string, float|int>, urutan: list<string>}
 * @phpstan-type Kelompok array{nama: string, kode: string|null, anggota: list<int>}
 */
final class AutoGrouping
{
    /** Percobaan tukar anggota pada pencarian lokal. */
    private const PERCOBAAN = 1500;

    /** Bobot biaya selain deviasi profil: ketimpangan L/P dan kurangnya ragam kecerdasan teratas (skala 0–100). */
    private const BOBOT_JK = 0.5;

    private const BOBOT_RAGAM = 0.3;

    /**
     * Kelompok kerja seimbang: urut kecerdasan teratas, bagi secara snake, lalu perbaiki dengan tukar anggota.
     *
     * @param  list<Siswa>  $siswa
     * @param  list<string>  $kode  urutan dimensi resmi
     * @return array{kelompok: list<Kelompok>, skor_keseimbangan: int}
     */
    public static function heterogen(array $siswa, array $kode, int $jumlah, int $seed): array
    {
        $jumlah = max(1, min($jumlah, count($siswa)));
        $peta = array_column($siswa, null, 'id');
        $posisi = array_flip($kode);
        usort($siswa, fn (array $a, array $b): int => [$posisi[$a['urutan'][0] ?? ''] ?? 99, -($a['persen'][$a['urutan'][0] ?? ''] ?? 0), $a['id']]
            <=> [$posisi[$b['urutan'][0] ?? ''] ?? 99, -($b['persen'][$b['urutan'][0] ?? ''] ?? 0), $b['id']]);

        $grup = array_fill(0, $jumlah, []);

        foreach ($siswa as $i => $s) {
            $kolom = $i % $jumlah;
            $grup[intdiv($i, $jumlah) % 2 === 0 ? $kolom : $jumlah - 1 - $kolom][] = $s['id'];
        }

        $acak = new Mulberry32($seed);
        $biaya = self::biaya($grup, $peta, $kode);

        for ($i = 0; $jumlah > 1 && $i < self::PERCOBAAN; $i++) {
            $a = $acak->indeks($jumlah);
            $b = $acak->indeks($jumlah);

            if ($a === $b) {
                continue;
            }

            $x = $acak->indeks(count($grup[$a]));
            $y = $acak->indeks(count($grup[$b]));
            $coba = $grup;
            [$coba[$a][$x], $coba[$b][$y]] = [$coba[$b][$y], $coba[$a][$x]];
            $baru = self::biaya($coba, $peta, $kode);

            if ($baru < $biaya) {
                [$grup, $biaya] = [$coba, $baru];
            }
        }

        return [
            'kelompok' => array_map(fn (array $g, int $i): array => ['nama' => 'Kelompok '.($i + 1), 'kode' => null, 'anggota' => array_values($g)], $grup, array_keys($grup)),
            'skor_keseimbangan' => self::skorKeseimbangan($grup, $peta, $kode),
        ];
    }

    /**
     * Kelompok minat: menurut kecerdasan teratas; yang tidak muat dialihkan ke pilihan berikutnya sesuai profilnya.
     *
     * @param  list<Siswa>  $siswa
     * @param  array<string, string>  $dimensi  kode → nama, urutan resmi
     * @return array{kelompok: list<Kelompok>, tanpa_kelompok: list<int>, persen_teratas: int}
     */
    public static function homogen(array $siswa, array $dimensi, ?int $maksKelompok = null, ?int $kapasitas = null): array
    {
        $hitung = array_fill_keys(array_keys($dimensi), 0);

        foreach ($siswa as $s) {
            if (isset($s['urutan'][0], $hitung[$s['urutan'][0]])) {
                $hitung[$s['urutan'][0]]++;
            }
        }

        arsort($hitung); // stabil: seri mengikuti urutan dimensi
        $pilihan = array_keys(array_filter($hitung));
        $pilihan = $maksKelompok === null ? $pilihan : array_slice($pilihan, 0, max(1, $maksKelompok));
        $grup = array_fill_keys(array_values(array_intersect(array_keys($dimensi), $pilihan)), []);
        usort($siswa, fn (array $a, array $b): int => [-($a['persen'][$a['urutan'][0] ?? ''] ?? 0), $a['id']] <=> [-($b['persen'][$b['urutan'][0] ?? ''] ?? 0), $b['id']]);
        $sisa = [];
        $teratas = 0;

        foreach ($siswa as $s) {
            $tujuan = null;

            foreach ($s['urutan'] as $k) {
                if (isset($grup[$k]) && ($kapasitas === null || count($grup[$k]) < $kapasitas)) {
                    $tujuan = $k;

                    break;
                }
            }

            if ($tujuan === null) {
                $sisa[] = $s['id'];

                continue;
            }

            $grup[$tujuan][] = $s['id'];
            $teratas += $tujuan === $s['urutan'][0] ? 1 : 0;
        }

        return [
            'kelompok' => array_map(fn (string $k): array => ['nama' => 'Kelompok '.$dimensi[$k], 'kode' => $k, 'anggota' => $grup[$k]], array_keys($grup)),
            'tanpa_kelompok' => $sisa,
            'persen_teratas' => $siswa === [] ? 0 : (int) round($teratas / count($siswa) * 100),
        ];
    }

    /**
     * 0–100 = max(0, round(100 − rata-rata deviasi × 2)).
     *
     * @param  list<list<int>>  $grup
     * @param  array<int, Siswa>  $peta
     * @param  list<string>  $kode
     */
    public static function skorKeseimbangan(array $grup, array $peta, array $kode): int
    {
        return (int) max(0, round(100 - self::deviasi($grup, $peta, $kode) * 2));
    }

    /**
     * Rata-rata selisih mutlak profil kelompok terhadap profil kelas (poin persen).
     *
     * @param  list<list<int>>  $grup
     * @param  array<int, Siswa>  $peta
     * @param  list<string>  $kode
     */
    private static function deviasi(array $grup, array $peta, array $kode): float
    {
        $grup = array_filter($grup);

        if ($grup === [] || $kode === []) {
            return 0.0;
        }

        $semua = array_merge(...array_values($grup));
        $total = 0.0;

        foreach ($kode as $k) {
            $kelas = self::rerata($semua, $peta, $k);

            foreach ($grup as $g) {
                $total += abs(self::rerata($g, $peta, $k) - $kelas);
            }
        }

        return $total / (count($grup) * count($kode));
    }

    /**
     * @param  list<list<int>>  $grup
     * @param  array<int, Siswa>  $peta
     * @param  list<string>  $kode
     */
    private static function biaya(array $grup, array $peta, array $kode): float
    {
        $semua = array_merge(...$grup);
        $putra = fn (array $ids): float => count(array_filter($ids, fn (int $id): bool => $peta[$id]['jk'] === 'L')) / max(1, count($ids)) * 100;
        $ragam = fn (array $ids): int => count(array_unique(array_map(fn (int $id): string => $peta[$id]['urutan'][0] ?? '', $ids)));
        $putraKelas = $putra($semua);
        $ragamKelas = $ragam($semua);
        $jk = $kurang = 0.0;

        foreach ($grup as $g) {
            $jk += abs($putra($g) - $putraKelas);
            $kurang += 100 - $ragam($g) / max(1, min(count($g), $ragamKelas)) * 100;
        }

        return self::deviasi($grup, $peta, $kode) + (self::BOBOT_JK * $jk + self::BOBOT_RAGAM * $kurang) / count($grup);
    }

    /**
     * @param  list<int>  $ids
     * @param  array<int, Siswa>  $peta
     */
    private static function rerata(array $ids, array $peta, string $kode): float
    {
        $n = 0.0;

        foreach ($ids as $id) {
            $n += $peta[$id]['persen'][$kode] ?? 0;
        }

        return $n / max(1, count($ids));
    }
}
