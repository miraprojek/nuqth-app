<?php

namespace App\Support\Potensi;

use App\Support\Format\AngkaId;

/**
 * Narasi KM berbasis aturan (SPEK-ANALISIS-POTENSI §A6): murni, tanpa AI dan tanpa DB. Teks berasal dari `potensi_teks`.
 *
 * @phpstan-type Dimensi array{nama: string, deskripsi: array<string, string>}
 * @phpstan-type Teks array{template: array<string, string>, arketipe: array<string, array{label: string, deskripsi: string, bidang: string}>, flag: array<string, string>, disclaimer: string}
 */
final class SusunNarasiKm
{
    private const MAKS_INTENSITAS = 4;

    private const MAKS_FOKUS = 3;

    private const MAKS_POSISI = 3;

    /** Selisih minimal (poin persen) di atas rata-rata kelas; tidak tertulis di spesifikasi (D-191). */
    public const SELISIH_POSISI = 10;

    /** Nama depan umum yang dilewati saat mencari nama panggilan. */
    private const BUKAN_PANGGILAN = ['muhammad', 'muhamad', 'mohammad', 'mohamad', 'muh', 'moh', 'm'];

    private const GAYA_DIMENSI = ['Visual' => ['G'], 'Auditori' => ['B', 'M'], 'Kinestetik' => ['K']];

    /**
     * @param  array<string, mixed>  $hasil  keluaran HitungPotensi (HITUNG_YA)
     * @param  array<string, Dimensi>  $dimensi  kode → isi, urutan resmi
     * @param  Teks  $teks
     * @param  array<string, float>|null  $rataKelas
     * @return array{paragraf: array<string, string>, label_profil: string|null, rekomendasi: list<array<string, string>>, disclaimer: string}
     */
    public static function susun(array $hasil, array $dimensi, array $teks, string $nama, ?array $rataKelas = null): array
    {
        /** @var list<string> $dominan */
        $dominan = $hasil['dominan'];
        /** @var list<string> $urutan */
        $urutan = $hasil['urutan'];
        $persen = $hasil['persen'];
        $panggilan = self::panggilan($nama);
        $isi = fn (string $kunci, array $ganti): string => strtr($teks['template'][$kunci] ?? '', array_combine(
            array_map(fn (string $k): string => '{'.$k.'}', array_keys($ganti)), array_map(strval(...), array_values($ganti))));
        $kolom = fn (string $k, string $f): string => trim((string) ($dimensi[$k]['deskripsi'][$f] ?? ''));
        $namaDim = fn (array $kode): string => self::gabung(array_map(fn (string $k): string => $dimensi[$k]['nama'], $kode));
        $p = [];

        $p['ringkasan'] = match (true) {
            $dominan === [] => "Jawaban Ananda {$nama} belum menunjukkan kecenderungan kecerdasan tertentu, sehingga profil belum dapat disimpulkan.",
            $hasil['dasar_dominan'] === 'TERTINGGI' => $isi('NARASI_RINGKASAN_RENDAH', ['nama' => $nama, 'dominan' => $namaDim($dominan), 'ambang' => AngkaId::nilai($hasil['ambang'], 0)]),
            count($dominan) >= 3 => $isi('NARASI_RINGKASAN_MULTI', ['nama' => $nama, 'dominan' => $namaDim($dominan), 'jumlah' => count($dominan)]),
            default => $isi('NARASI_RINGKASAN', ['nama' => $nama, 'dominan' => $namaDim($dominan)]),
        };

        $menonjol = array_slice(array_values(array_intersect($urutan, $dominan)), 0, self::MAKS_INTENSITAS);
        $p['intensitas'] = implode(' ', array_map(fn (string $k): string => $isi('NARASI_INTENSITAS', [
            'dimensi' => $dimensi[$k]['nama'], 'band' => $hasil['kategori'][$k], 'persen' => self::persen($persen[$k]),
            'kekuatan' => self::sambung(self::kalimatPertama($kolom($k, 'kekuatan'))),
        ]), $menonjol));

        $dua = array_values(array_filter(array_slice($urutan, 0, 2), fn (string $k): bool => $persen[$k] > 0));
        $arketipe = null;

        if (count($dua) === 2) {
            $dua = array_values(array_intersect(array_keys($dimensi), $dua));
            $arketipe = $teks['arketipe'][implode('', $dua)] ?? null;
        }

        if ($arketipe !== null) {
            $p['kombinasi'] = $isi('NARASI_KOMBINASI', ['a' => $dimensi[$dua[0]]['nama'], 'b' => $dimensi[$dua[1]]['nama'], ...$arketipe]);
        }

        $rendah = $urutan === [] ? null : $urutan[count($urutan) - 1];

        if ($rendah !== null && in_array($hasil['kategori'][$rendah], ['Rendah', 'Sedang'], true) && ! in_array($rendah, $dominan, true) && $kolom($rendah, 'saran') !== '') {
            $p['pengembangan'] = $isi('NARASI_PENGEMBANGAN', ['dimensi' => $dimensi[$rendah]['nama'], 'persen' => self::persen($persen[$rendah]), 'saran' => self::sambung($kolom($rendah, 'saran'))]);
        }

        if ($rataKelas !== null) {
            $lebih = [];

            foreach ($urutan as $k) {
                if (isset($rataKelas[$k]) && $persen[$k] - $rataKelas[$k] >= self::SELISIH_POSISI) {
                    $lebih[$k] = $persen[$k] - $rataKelas[$k];
                }
            }

            arsort($lebih);
            $lebih = array_slice($lebih, 0, self::MAKS_POSISI, true);

            if ($lebih !== []) {
                $p['posisi'] = $isi('NARASI_POSISI', ['unggul' => self::gabung(array_map(
                    fn (string $k, float $v): string => $dimensi[$k]['nama'].' (+'.AngkaId::nilai(round($v), 0).' poin)', array_keys($lebih), $lebih))]);
            }
        }

        $gaya = (string) $hasil['gaya_belajar'];

        if ($gaya !== '') {
            $media = [];

            foreach (self::GAYA_DIMENSI as $g => $kode) {
                foreach (str_contains($gaya, $g) ? $kode : [] as $k) {
                    $media[] = self::sambung($kolom($k, 'media_belajar'));
                }
            }

            $p['gaya'] = $isi('NARASI_GAYA', ['gaya' => $gaya, 'media' => implode('; ', array_unique(array_filter($media)))]);
        }

        $fokus = array_slice(count($dominan) > 0 && $hasil['dasar_dominan'] === 'AMBANG' ? $menonjol : $dua, 0, self::MAKS_FOKUS);
        $fokus = $fokus === [] ? array_slice($menonjol, 0, self::MAKS_FOKUS) : $fokus;

        if ($fokus !== []) {
            $p['ortu'] = $isi('NARASI_ORTU', ['saran' => implode(' ', array_map(fn (string $k): string => $kolom($k, 'saran'), $fokus))]);
            $p['guru'] = $isi('NARASI_GURU', ['strategi' => implode(' ', array_map(fn (string $k): string => $kolom($k, 'strategi_guru'), $fokus))]);
        }

        if ($hasil['flag_kualitas'] !== []) {
            $p['kualitas'] = $isi('NARASI_KUALITAS', ['masalah' => self::gabung(array_map(fn (string $f): string => $teks['flag'][$f] ?? $f, $hasil['flag_kualitas']))]);
        }

        $p['penutup'] = $isi('NARASI_PENUTUP', ['panggilan' => $panggilan]);

        return [
            'paragraf' => array_filter($p, fn (string $t): bool => $t !== ''),
            'label_profil' => count($dominan) === 1 ? 'Unggul '.$dimensi[$dominan[0]]['nama'] : ($dominan === [] ? null : $arketipe['label'] ?? null),
            'rekomendasi' => array_map(fn (string $k): array => [
                'kode' => $k, 'nama' => $dimensi[$k]['nama'], 'kekuatan' => $kolom($k, 'kekuatan'), 'belajar' => $kolom($k, 'media_belajar'),
                'ekskul' => $kolom($k, 'ekstrakurikuler'), 'jurusan' => $kolom($k, 'jurusan_kuliah'), 'karier' => $kolom($k, 'karier_potensial'),
            ], $fokus),
            'disclaimer' => $teks['disclaimer'],
        ];
    }

    /** "Muhammad Rizki Pratama" → "Rizki". Bila semua kata dilewati, kata pertama dipakai. */
    public static function panggilan(string $nama): string
    {
        $kata = preg_split('/\s+/u', trim($nama), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($kata as $k) {
            if (! in_array(mb_strtolower(rtrim($k, '.,')), self::BUKAN_PANGGILAN, true)) {
                return $k;
            }
        }

        return $kata[0] ?? '';
    }

    /** @param  list<string>  $x */
    public static function gabung(array $x): string
    {
        $akhir = array_pop($x);

        return match (count($x)) {
            0 => (string) $akhir,
            1 => "{$x[0]} dan {$akhir}",
            default => implode(', ', $x).", dan {$akhir}",
        };
    }

    private static function persen(float|int $v): string
    {
        return AngkaId::nilai($v, fmod((float) $v, 1.0) === 0.0 ? 0 : 1);
    }

    private static function kalimatPertama(string $t): string
    {
        return preg_split('/(?<=[.!?])\s+/u', $t, 2)[0] ?? $t;
    }

    /** Sisipkan di tengah kalimat: huruf awal kecil, tanpa titik akhir. */
    private static function sambung(string $t): string
    {
        $t = rtrim(trim($t), '.');

        return mb_strtolower(mb_substr($t, 0, 1)).mb_substr($t, 1);
    }
}
