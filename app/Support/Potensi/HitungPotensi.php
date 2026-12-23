<?php

namespace App\Support\Potensi;

use InvalidArgumentException;

/**
 * Mesin skor potensi (SPEK-ANALISIS-POTENSI §A5 & §B5): fungsi murni tanpa DB. Aturan HITUNG_YA wajib lolos uji
 * paritas 24/24 terhadap aplikasi KM lama; naikkan `VERSI` bila aturan berubah supaya hasil lama bisa dihitung ulang.
 *
 * @phpstan-type Butir array{id: string, kode_dimensi: string, arah?: string, kunci?: string|null}
 * @phpstan-type Dimensi array{kode: string, nama: string, urut: int}
 * @phpstan-type Masukan array{metode: string, skala: string, jenis: string, ambang?: float|int|null, fallback?: bool, min_detik?: int|null,
 *     dimensi: list<Dimensi>, butir: list<Butir>, jawaban: array<string, mixed>,
 *     kategori: list<array{dimensi_kode?: string|null, batas_atas: float|int, label: string}>,
 *     durasi?: int|null, kosong_tidak?: bool, norma?: list<array{skor_mentah: int, persentil: float|int, n_sampel: int}>}
 */
final class HitungPotensi
{
    public const VERSI = 1;

    /** `min_detik` tersimpan untuk angket 80 butir, lalu diskalakan menurut jumlah butir. */
    private const BUTIR_ACUAN = 80;

    private const TIDAK = ['0', 'tidak', 'no', 'n', 'false', 't', '-', 'x0', 'bukan'];

    private const SELISIH_GAYA = 10;

    private const PORSI_POLA_LURUS = 0.9;

    private const SELISIH_INKONSISTEN = 1.5;

    private const NORMA_MINIMAL = 30;

    /**
     * @param  Masukan  $m
     * @return array<string, mixed>
     */
    public static function hitung(array $m): array
    {
        usort($m['dimensi'], fn (array $a, array $b): int => $a['urut'] <=> $b['urut']);

        return match ($m['metode']) {
            'HITUNG_YA' => self::hitungYa($m),
            'RERATA_LIKERT' => self::rerataLikert($m),
            'JUMLAH_BENAR' => self::jumlahBenar($m),
            'EKSTERNAL' => self::eksternal($m['jawaban']),
            default => throw new InvalidArgumentException("Metode skor tidak dikenal: {$m['metode']}."),
        };
    }

    /** Normalisasi §A5.1: null = belum dijawab; teks selain daftar "tidak" dihitung Ya (meniru Excel lama). */
    public static function normalisasi(mixed $v): ?bool
    {
        if ($v === null || $v === '') {
            return null;
        }

        if (is_bool($v)) {
            return $v;
        }

        if (is_int($v) || is_float($v)) {
            return $v != 0;
        }

        $teks = mb_strtolower(trim((string) $v));

        return $teks === '' ? null : ! in_array($teks, self::TIDAK, true);
    }

    /**
     * @param  Masukan  $m
     * @return array<string, mixed>
     */
    private static function hitungYa(array $m): array
    {
        $kode = array_column($m['dimensi'], 'kode');
        $skor = $maks = array_fill_keys($kode, 0);
        $terjawab = $ya = $jumlah = 0;

        foreach ($m['butir'] as $b) {
            if (! isset($maks[$b['kode_dimensi']])) {
                continue;
            }

            $jumlah++;
            $maks[$b['kode_dimensi']]++;
            $jawab = self::normalisasi($m['jawaban'][$b['id']] ?? null) ?? (($m['kosong_tidak'] ?? false) ? false : null);
            $terjawab += $jawab === null ? 0 : 1;

            if ($jawab === true) {
                $skor[$b['kode_dimensi']]++;
                $ya++;
            }
        }

        $kode = array_values(array_filter($kode, fn (string $k): bool => $maks[$k] > 0));
        $persen = $kategori = [];

        foreach ($kode as $k) {
            $persen[$k] = round($skor[$k] * 100 / $maks[$k], 2);
            $kategori[$k] = self::kategori($m['kategori'], $k, $persen[$k]);
        }

        $ambang = (float) ($m['ambang'] ?? 70);
        $tertinggi = $persen === [] ? 0.0 : max($persen);
        $dominan = array_values(array_filter($kode, fn (string $k): bool => $persen[$k] >= $ambang));
        $dasar = 'AMBANG';

        if ($dominan === []) {
            $pakai = ($m['fallback'] ?? true) && $tertinggi > 0;
            $dominan = $pakai ? array_values(array_filter($kode, fn (string $k): bool => $persen[$k] === $tertinggi)) : [];
            $dasar = $pakai ? 'TERTINGGI' : 'KOSONG';
        }

        $flag = [];

        if ($terjawab < $jumlah) {
            $flag[] = 'TIDAK_LENGKAP';
        } elseif ($jumlah > 0 && $ya === $jumlah) {
            $flag[] = 'SERAGAM_YA';
        } elseif ($jumlah > 0 && $ya === 0) {
            $flag[] = 'SERAGAM_TIDAK';
        }

        if (self::terlaluCepat($m, $jumlah)) {
            $flag[] = 'TERLALU_CEPAT';
        }

        if (count($kode) > 2 && $dasar === 'AMBANG' && count($dominan) === count($kode)) {
            $flag[] = 'SEMUA_DOMINAN';
        }

        return [
            ...self::dasar($m, $kode, array_intersect_key($skor, $persen), array_intersect_key($maks, $persen), $persen, $kategori, $dominan, $dasar, $flag),
            'skor_total' => (float) $ya,
            'total_item' => $jumlah,
            'terjawab' => $terjawab,
            'ambang' => $ambang,
            'gaya_belajar' => self::gayaBelajar($m, $persen, $dominan),
        ];
    }

    /**
     * @param  Masukan  $m
     * @return array<string, mixed>
     */
    private static function rerataLikert(array $m): array
    {
        [$min, $max] = match ($m['skala']) {
            'LIKERT_4' => [1, 4],
            'LIKERT_5' => [1, 5],
            default => throw new InvalidArgumentException("Skala {$m['skala']} bukan Likert."),
        };
        $nilai = $asli = [];
        $jumlah = 0;
        $kode = array_column($m['dimensi'], 'kode');

        foreach ($m['butir'] as $b) {
            if (! in_array($b['kode_dimensi'], $kode, true)) {
                continue;
            }

            $jumlah++;
            $v = filter_var($m['jawaban'][$b['id']] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);

            if ($v === false) {
                continue;
            }

            $asli[] = $v;
            $negatif = ($b['arah'] ?? 'POSITIF') === 'NEGATIF';
            $nilai[$b['kode_dimensi']][$negatif ? 'negatif' : 'positif'][] = $negatif ? $min + $max - $v : $v;
        }

        $skor = $maks = $rerata = $persen = $kategori = [];
        $inkonsisten = false;

        foreach ($kode as $k) {
            $positif = $nilai[$k]['positif'] ?? [];
            $negatif = $nilai[$k]['negatif'] ?? [];
            $semua = [...$positif, ...$negatif];

            if ($semua === []) {
                continue;
            }

            $skor[$k] = array_sum($semua);
            $maks[$k] = count($semua) * $max;
            $mentah = array_sum($semua) / count($semua);
            $rerata[$k] = round($mentah, 2);
            $persen[$k] = round(($mentah - $min) / ($max - $min) * 100, 2);
            $kategori[$k] = self::kategori($m['kategori'], $k, $persen[$k]);
            $inkonsisten = $inkonsisten || ($positif !== [] && $negatif !== []
                && abs(array_sum($positif) / count($positif) - array_sum($negatif) / count($negatif)) > self::SELISIH_INKONSISTEN);
        }

        $ada = array_keys($persen);
        $flag = [];

        if (count($asli) < $jumlah) {
            $flag[] = 'TIDAK_LENGKAP';
        }

        if (self::terlaluCepat($m, $jumlah)) {
            $flag[] = 'TERLALU_CEPAT';
        }

        if ($asli !== [] && max(array_count_values($asli)) / count($asli) >= self::PORSI_POLA_LURUS) {
            $flag[] = 'POLA_LURUS';
        }

        if ($inkonsisten) {
            $flag[] = 'INKONSISTEN';
        }

        $dominan = $ada === [] ? [] : array_values(array_filter($ada, fn (string $k): bool => $persen[$k] === max($persen)));
        $peringkat = self::peringkatKategori($m['kategori']);
        $level = array_map(fn (string $label): int => $peringkat[$label] ?? 0, $kategori);

        return [
            ...self::dasar($m, $ada, $skor, $maks, $persen, $kategori, $dominan, $ada === [] ? 'KOSONG' : 'TERTINGGI', $flag),
            'rerata' => $rerata,
            'skor_total' => $persen === [] ? null : round(array_sum($persen) / count($persen), 2),
            'area_kembang' => $level === [] ? [] : array_values(array_filter($ada, fn (string $k): bool => $level[$k] === min($level))),
            'total_item' => $jumlah,
            'terjawab' => count($asli),
        ];
    }

    /**
     * Skor Penalaran internal: jumlah benar + persentil norma lokal. TIDAK pernah dikonversi menjadi angka IQ (§B2).
     *
     * @param  Masukan  $m
     * @return array<string, mixed>
     */
    private static function jumlahBenar(array $m): array
    {
        $kode = array_column($m['dimensi'], 'kode');
        $skor = $maks = array_fill_keys($kode, 0);
        $jumlah = $terjawab = 0;

        foreach ($m['butir'] as $b) {
            if (! isset($maks[$b['kode_dimensi']])) {
                continue;
            }

            $jumlah++;
            $maks[$b['kode_dimensi']]++;
            $v = $m['jawaban'][$b['id']] ?? null;
            $terjawab += $v === null || $v === '' ? 0 : 1;
            $skor[$b['kode_dimensi']] += ($b['kunci'] ?? null) !== null && $v === $b['kunci'] ? 1 : 0;
        }

        $kode = array_values(array_filter($kode, fn (string $k): bool => $maks[$k] > 0));
        $persen = $kategori = [];

        foreach ($kode as $k) {
            $persen[$k] = round($skor[$k] * 100 / $maks[$k], 2);
            $kategori[$k] = self::kategori($m['kategori'], $k, $persen[$k]);
        }

        $total = array_sum($skor);
        $norma = array_filter($m['norma'] ?? [], fn (array $n): bool => $n['n_sampel'] >= self::NORMA_MINIMAL && $n['skor_mentah'] === $total);
        $flag = array_values(array_filter([
            $terjawab < $jumlah ? 'TIDAK_LENGKAP' : null,
            self::terlaluCepat($m, $jumlah) ? 'TERLALU_CEPAT' : null,
            $norma === [] ? 'NORMA_BELUM_ADA' : null,
        ]));

        return [
            ...self::dasar($m, $kode, array_intersect_key($skor, $persen), array_intersect_key($maks, $persen), $persen, $kategori, [], null, $flag),
            'skor_total' => (float) $total,
            'persentil' => $norma === [] ? null : (float) reset($norma)['persentil'],
            'total_item' => $jumlah,
            'terjawab' => $terjawab,
        ];
    }

    /**
     * Hasil psikolog: hanya diperiksa kelengkapannya, tidak dihitung ulang (§B2, §B5).
     *
     * @param  array<string, mixed>  $j
     * @return array{sah: bool, galat: array<string, string>}
     */
    private static function eksternal(array $j): array
    {
        $galat = [];

        if (! is_numeric($j['nilai'] ?? null) || $j['nilai'] < 40 || $j['nilai'] > 160) {
            $galat['nilai'] = 'Nilai harus angka antara 40 dan 160.';
        }

        foreach (['alat_tes' => 'Alat tes', 'psikolog' => 'Nama psikolog', 'klasifikasi' => 'Klasifikasi'] as $k => $label) {
            if (trim((string) ($j[$k] ?? '')) === '') {
                $galat[$k] = "{$label} wajib diisi sesuai laporan psikolog.";
            }
        }

        return ['sah' => $galat === [], 'galat' => $galat];
    }

    /**
     * @param  Masukan  $m
     * @param  list<string>  $kode
     * @param  array<string, int>  $skor
     * @param  array<string, int>  $maks
     * @param  array<string, float>  $persen
     * @param  array<string, string>  $kategori
     * @param  list<string>  $dominan
     * @param  list<string>  $flag
     * @return array<string, mixed>
     */
    private static function dasar(array $m, array $kode, array $skor, array $maks, array $persen, array $kategori, array $dominan, ?string $dasar, array $flag): array
    {
        $nama = array_column($m['dimensi'], 'nama', 'kode');
        $urutan = $kode; // sudah menurut urut dimensi; usort PHP stabil, jadi seri tetap mengikuti urut
        usort($urutan, fn (string $a, string $b): int => $persen[$b] <=> $persen[$a]);

        return [
            'skor' => $skor, 'maks' => $maks, 'persen' => $persen, 'kategori' => $kategori,
            'rerata' => null, 'persentil' => null, 'gaya_belajar' => '',
            'dominan' => $dominan, 'dominan_kode' => implode(' ', $dominan),
            'dominan_nama' => implode(', ', array_map(fn (string $k): string => $nama[$k], $dominan)),
            'dasar_dominan' => $dasar, 'urutan' => $urutan, 'flag_kualitas' => $flag,
            'versi_mesin' => self::VERSI,
        ];
    }

    /** @param  Masukan  $m */
    private static function terlaluCepat(array $m, int $jumlah): bool
    {
        $durasi = $m['durasi'] ?? null;
        $min = $m['min_detik'] ?? null;

        return $durasi !== null && $min !== null && $durasi < round($min * $jumlah / self::BUTIR_ACUAN);
    }

    /** @param  list<array{dimensi_kode?: string|null, batas_atas: float|int, label: string}>  $daftar */
    private static function kategori(array $daftar, string $kode, float $persen): string
    {
        $khusus = array_filter($daftar, fn (array $k): bool => ($k['dimensi_kode'] ?? null) === $kode);
        $pakai = $khusus !== [] ? $khusus : array_filter($daftar, fn (array $k): bool => ($k['dimensi_kode'] ?? null) === null);
        usort($pakai, fn (array $a, array $b): int => $a['batas_atas'] <=> $b['batas_atas']);

        foreach ($pakai as $k) {
            if ($persen <= $k['batas_atas']) {
                return $k['label'];
            }
        }

        return $pakai === [] ? '' : end($pakai)['label'];
    }

    /**
     * @param  list<array{dimensi_kode?: string|null, batas_atas: float|int, label: string}>  $daftar
     * @return array<string, int> label → peringkat (rendah ke tinggi)
     */
    private static function peringkatKategori(array $daftar): array
    {
        usort($daftar, fn (array $a, array $b): int => $a['batas_atas'] <=> $b['batas_atas']);

        return array_flip(array_values(array_unique(array_column($daftar, 'label'))));
    }

    /**
     * Indikasi gaya belajar §A5.5: turunan profil KM, atau nama dimensi dominan untuk instrumen VAK.
     *
     * @param  Masukan  $m
     * @param  array<string, float>  $persen
     * @param  list<string>  $dominan
     */
    private static function gayaBelajar(array $m, array $persen, array $dominan): string
    {
        if ($m['jenis'] === 'VAK') {
            $nama = array_column($m['dimensi'], 'nama', 'kode');

            return implode(' & ', array_map(fn (string $k): string => $nama[$k], $dominan));
        }

        if ($m['jenis'] !== 'KM' || ! isset($persen['G'], $persen['B'], $persen['M'], $persen['K'])) {
            return '';
        }

        $nilai = ['Visual' => $persen['G'], 'Auditori' => ($persen['B'] + $persen['M']) / 2, 'Kinestetik' => $persen['K']];
        arsort($nilai); // stabil sejak PHP 8
        $nama = array_keys($nilai);
        [$a, $b, $c] = array_values($nilai);

        return match (true) {
            $a <= 0 => '',
            $a - $b >= self::SELISIH_GAYA => $nama[0],
            $a - $c < self::SELISIH_GAYA => 'Multi (Visual, Auditori, Kinestetik)',
            default => "Multi ({$nama[0]} & {$nama[1]})",
        };
    }
}
