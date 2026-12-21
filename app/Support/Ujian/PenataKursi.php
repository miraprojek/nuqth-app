<?php

namespace App\Support\Ujian;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Smart Seating (Tahap 12C-2, D-151): murni dan deterministik (pola acak memakai benih yang disimpan event).
 *
 * 1. Pisah L/P: ruang bertanda manual dihormati; ruang bebas (belum bertanda atau bertanda otomatis) dibagi dengan
 *    mencoba setiap titik potong "k ruang bebas pertama = L, sisanya = P", memilih yang paling sedikit menyisakan
 *    peserta tanpa kursi, lalu yang keterisian L dan P-nya paling seimbang.
 * 2. Dalam tiap kelompok, kursi diisi berurutan (baris demi baris) menurut pola: urut absen, acak, silang tingkat, atau
 *    silang kelas. Pola silang memilih antrean terpanjang yang berbeda dari tetangga kiri dan depan.
 *
 * @phpstan-type Ruang array{id: int, kolom: int, kosong: list<int>, jk: 'L'|'P'|null, manual: bool}
 * @phpstan-type Peserta array{id: int, jk: 'L'|'P', kelas: int, tingkat: int, urut: string}
 */
final class PenataKursi
{
    /**
     * @param  list<Ruang>  $ruang  urut tampil; `kosong` = nomor kursi bebas, menaik
     * @param  list<Peserta>  $peserta  yang belum berkursi
     * @param  array<int, array<int, array{kelas: int, tingkat: int}>>  $terisi  ruang → kursi → penghuni lama (untuk pola silang)
     * @return array{kursi: array<int, array{0: int, 1: int}>, jk: array<int, 'L'|'P'|null>, sisa: int}
     */
    public function tata(array $ruang, array $peserta, string $pola, bool $pisah, int $benih = 1, array $terisi = []): array
    {
        $label = $pisah ? $this->potong($ruang, $peserta) : array_fill_keys(array_column($ruang, 'id'), null);
        $kelompok = $pisah ? ['L', 'P'] : [null];
        $kursi = [];
        $sisa = 0;

        foreach ($kelompok as $jk) {
            $antre = array_values(array_filter($peserta, fn (array $p): bool => $jk === null || $p['jk'] === $jk));
            $ruangKu = array_values(array_filter($ruang, fn (array $r): bool => $label[$r['id']] === $jk));
            $hasil = $this->isi($ruangKu, $antre, $pola, $benih, $terisi);
            $kursi += $hasil['kursi'];
            $sisa += $hasil['sisa'];
        }

        return ['kursi' => $kursi, 'jk' => $label, 'sisa' => $sisa];
    }

    /**
     * @param  list<Ruang>  $ruang
     * @param  list<Peserta>  $peserta
     * @return array<int, 'L'|'P'|null>
     */
    private function potong(array $ruang, array $peserta): array
    {
        $butuh = ['L' => 0, 'P' => 0];

        foreach ($peserta as $p) {
            $butuh[$p['jk']]++;
        }

        $tetap = ['L' => 0, 'P' => 0];
        $bebas = [];

        foreach ($ruang as $r) {
            $r['manual'] && $r['jk'] !== null ? $tetap[$r['jk']] += count($r['kosong']) : $bebas[] = $r;
        }

        $terbaik = null;

        for ($k = 0; $k <= count($bebas); $k++) {
            $kap = $tetap;

            foreach ($bebas as $i => $r) {
                $kap[$i < $k ? 'L' : 'P'] += count($r['kosong']);
            }

            $sisa = max(0, $butuh['L'] - $kap['L']) + max(0, $butuh['P'] - $kap['P']);
            $timpang = abs(($kap['L'] > 0 ? $butuh['L'] / $kap['L'] : ($butuh['L'] > 0 ? 9 : 0)) - ($kap['P'] > 0 ? $butuh['P'] / $kap['P'] : ($butuh['P'] > 0 ? 9 : 0)));
            $nilai = [$sisa, round($timpang, 6), $k];

            if ($terbaik === null || $nilai < $terbaik[0]) {
                $terbaik = [$nilai, $k];
            }
        }

        $label = [];
        $i = 0;

        foreach ($ruang as $r) {
            $label[$r['id']] = $r['manual'] && $r['jk'] !== null ? $r['jk'] : ($i++ < $terbaik[1] ? 'L' : 'P');
        }

        return $label;
    }

    /**
     * @param  list<Ruang>  $ruang
     * @param  list<Peserta>  $antre
     * @param  array<int, array<int, array{kelas: int, tingkat: int}>>  $terisi
     * @return array{kursi: array<int, array{0: int, 1: int}>, sisa: int}
     */
    private function isi(array $ruang, array $antre, string $pola, int $benih, array $terisi): array
    {
        usort($antre, fn (array $a, array $b): int => [$a['urut'], $a['id']] <=> [$b['urut'], $b['id']]);

        if ($pola === 'acak') {
            $antre = (new Randomizer(new Mt19937($benih)))->shuffleArray($antre);
        }

        $kunci = match ($pola) {
            'silang_tingkat' => 'tingkat',
            'silang_kelas' => 'kelas',
            default => null,
        };
        $kursi = [];

        if ($kunci === null) {
            foreach ($ruang as $r) {
                foreach ($r['kosong'] as $no) {
                    if ($antre === []) {
                        break 2;
                    }

                    $kursi[array_shift($antre)['id']] = [$r['id'], $no];
                }
            }

            return ['kursi' => $kursi, 'sisa' => count($antre)];
        }

        // Pola silang: antrean per tingkat/kelas, kursi diisi dari antrean terpanjang yang beda dari kiri & depan.
        $per = [];

        foreach ($antre as $p) {
            $per[$p[$kunci]][] = $p;
        }

        $sisa = count($antre);

        foreach ($ruang as $r) {
            $isi = [];

            foreach ($terisi[$r['id']] ?? [] as $no => $p) {
                $isi[$no] = $kunci === 'tingkat' ? $p['tingkat'] : $p['kelas'];
            }

            foreach ($r['kosong'] as $no) {
                if ($sisa === 0) {
                    break 2;
                }

                $hindari = array_filter([($no - 1) % $r['kolom'] !== 0 ? ($isi[$no - 1] ?? null) : null, $isi[$no - $r['kolom']] ?? null], fn (?int $v): bool => $v !== null);
                $pilih = null;

                foreach ($per as $g => $daftar) {
                    if ($daftar === []) {
                        continue;
                    }

                    $skor = [in_array($g, $hindari, true) ? 1 : 0, -count($daftar), $g];

                    if ($pilih === null || $skor < $pilih[0]) {
                        $pilih = [$skor, $g];
                    }
                }

                $p = array_shift($per[$pilih[1]]);
                $kursi[$p['id']] = [$r['id'], $no];
                $isi[$no] = $p[$kunci];
                $sisa--;
            }
        }

        return ['kursi' => $kursi, 'sisa' => $sisa];
    }
}
