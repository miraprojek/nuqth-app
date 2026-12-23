<?php

namespace App\Support\Potensi;

/**
 * Narasi EQ dan SQ berbasis aturan (SPEK-ANALISIS-POTENSI §B6): murni, tanpa AI dan tanpa DB. Teks berasal dari `potensi_teks`.
 *
 * @phpstan-type Dimensi array{nama: string, deskripsi: array<string, string>}
 */
final class SusunNarasiEqSq
{
    private const MAKS_KEKUATAN = 2;

    /** Di atas persen ini ciri_tinggi layak disebut; di bawahnya klaim "sudah mampu" menyesatkan. */
    private const BATAS_BAIK = 60;

    /**
     * Dua dimensi tertinggi sebagai kekuatan, dan satu dimensi terendah (di luar kekuatan) sebagai area yang dilatih.
     *
     * @param  array<string, float|int>  $persen
     * @param  list<string>  $urutan  tertinggi lebih dulu
     * @return array{kekuatan: list<string>, area: string|null}
     */
    public static function sorot(array $persen, array $urutan): array
    {
        $kuat = array_slice($urutan, 0, self::MAKS_KEKUATAN);
        $akhir = $urutan === [] ? null : $urutan[count($urutan) - 1];

        return ['kekuatan' => $kuat, 'area' => $akhir === null || in_array($akhir, $kuat, true) || $persen[$akhir] >= $persen[$kuat[0]] ? null : $akhir];
    }

    /**
     * @param  array{persen: array<string, float|int>, urutan: list<string>, flag_kualitas: list<string>, kategori_total: string}  $hasil
     * @param  array<string, Dimensi>  $dimensi
     * @param  array{template: array<string, string>, flag: array<string, string>, disclaimer: string}  $teks
     * @return array{paragraf: array<string, string>, rekomendasi: list<array<string, string>>, disclaimer: string}
     */
    public static function susun(array $hasil, array $dimensi, array $teks, string $nama): array
    {
        $isi = fn (string $kunci, array $ganti): string => trim(self::isi($teks['template'][$kunci] ?? '', $ganti));
        $kolom = fn (?string $k, string $f): string => $k === null ? '' : trim($dimensi[$k]['deskripsi'][$f] ?? '');
        ['kekuatan' => $kuat, 'area' => $area] = self::sorot($hasil['persen'], $hasil['urutan']);
        $ciri = implode(' ', array_filter(array_map(fn (string $k): string => $hasil['persen'][$k] > self::BATAS_BAIK ? $kolom($k, 'ciri_tinggi') : '', $kuat)));
        $fokus = $area ?? $kuat[0] ?? null;
        $p = [];

        if ($kuat === []) {
            $p['ringkasan'] = "Jawaban Ananda {$nama} belum cukup untuk disimpulkan.";
        } else {
            $p['ringkasan'] = $isi('RINGKASAN', ['nama' => $nama, 'kategori' => $hasil['kategori_total'], 'kekuatan' => SusunNarasiKm::gabung(array_map(fn (string $k): string => $dimensi[$k]['nama'], $kuat))]);
            $p['kekuatan'] = $ciri === '' ? '' : $isi('KEKUATAN', ['ciri' => $ciri]);
            $p['pengembangan'] = $area === null ? '' : $isi('AREA', ['dimensi' => $dimensi[$area]['nama'], 'saran' => $kolom($area, 'saran_santri'),
                'ciri' => $hasil['persen'][$area] > self::BATAS_BAIK ? 'Kemampuannya sudah baik dan dapat terus ditingkatkan.' : $kolom($area, 'ciri_berkembang')]);
            $p['ortu'] = $isi('WALI', ['saran' => $kolom($fokus, 'saran_wali')]);
            $p['guru'] = $isi('USTADZ', ['saran' => $kolom($fokus, 'strategi_ustadz')]);
        }

        if ($hasil['flag_kualitas'] !== []) {
            $p['kualitas'] = $isi('KUALITAS', ['masalah' => SusunNarasiKm::gabung(array_map(fn (string $f): string => $teks['flag'][$f] ?? $f, $hasil['flag_kualitas']))]);
        }

        $p['penutup'] = $isi('PENUTUP', ['panggilan' => SusunNarasiKm::panggilan($nama)]);

        return ['paragraf' => array_filter($p, fn (string $t): bool => $t !== ''), 'rekomendasi' => [], 'disclaimer' => $teks['disclaimer']];
    }

    /** @param  array<string, string>  $ganti */
    public static function isi(string $template, array $ganti): string
    {
        return strtr($template, array_combine(array_map(fn (string $k): string => '{'.$k.'}', array_keys($ganti)), array_values($ganti)));
    }
}
