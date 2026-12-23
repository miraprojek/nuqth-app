<?php

use App\Support\Potensi\HitungPotensi;

function dataKm(): array
{
    static $d = null;

    return $d ??= json_decode((string) file_get_contents(__DIR__.'/../../../database/data/km_master_data.json'), true);
}

const BAND_UJI = [['batas_atas' => 30, 'label' => 'Rendah'], ['batas_atas' => 60, 'label' => 'Sedang'], ['batas_atas' => 80, 'label' => 'Tinggi'], ['batas_atas' => 100, 'label' => 'Sangat Tinggi']];

/** Masukan mesin untuk 80 butir KM asli. */
function masukanKm(array $jawaban, array $ganti = []): array
{
    $d = dataKm();

    return [
        'metode' => 'HITUNG_YA', 'skala' => 'YA_TIDAK', 'jenis' => 'KM', 'ambang' => 70, 'fallback' => true, 'min_detik' => 120,
        'dimensi' => array_values(array_filter($d['dimensi'], fn ($x) => $x['instrumen_id'] === 'KM' && $x['aktif'])),
        'butir' => array_map(fn ($i) => ['id' => $i['item_id'], 'kode_dimensi' => $i['kode_dimensi']], array_values(array_filter($d['item'], fn ($i) => $i['instrumen_id'] === 'KM' && $i['aktif']))),
        'jawaban' => $jawaban, 'kategori' => BAND_UJI, ...$ganti,
    ];
}

/** Jawab Ya sebanyak n butir pertama per dimensi. */
function jawabKm(array $ya): array
{
    $hitung = [];
    $j = [];

    foreach (dataKm()['item'] as $i) {
        if ($i['instrumen_id'] === 'KM' && $i['aktif']) {
            $hitung[$i['kode_dimensi']] = ($hitung[$i['kode_dimensi']] ?? 0) + 1;
            $j[$i['item_id']] = $hitung[$i['kode_dimensi']] <= ($ya[$i['kode_dimensi']] ?? 0) ? 1 : 0;
        }
    }

    return $j;
}

it('memberi skor dan dominan identik dengan aplikasi KM lama pada 24 dari 24 sampel', function () {
    $uji = dataKm()['uji_paritas'];
    expect($uji['sampel'])->toHaveCount(24);

    foreach ($uji['sampel'] as $s) {
        $jawaban = [];

        foreach (mb_str_split($s['jawaban']) as $i => $c) {
            $jawaban[sprintf('KM-%03d', $i + 1)] = trim($c);
        }

        $h = HitungPotensi::hitung(masukanKm($jawaban, ['kosong_tidak' => true]));

        expect(array_values(array_map(fn ($k) => $h['skor'][$k], ['B', 'L', 'G', 'K', 'M', 'R', 'I', 'N'])))->toBe($s['skor'], "Skor NIS {$s['nis']}")
            ->and($h['dominan_kode'])->toBe($s['dominan'], "Dominan NIS {$s['nis']}");
    }
});

it('menormalkan jawaban seperti Excel lama', function (mixed $v, ?bool $harap) {
    expect(HitungPotensi::normalisasi($v))->toBe($harap);
})->with([[null, null], ['', null], [true, true], [1, true], [0, false], [false, false], ['Tidak', false], ['BUKAN', false], ['x0', false], ['-', false], ['x', true], ['v', true], ['Ya', true]]);

it('memakai ambang, seri tertinggi, dan keadaan kosong', function () {
    $ambang = HitungPotensi::hitung(masukanKm(jawabKm(['B' => 7, 'G' => 8, 'N' => 3])));
    expect($ambang['dominan'])->toBe(['B', 'G'])->and($ambang['dasar_dominan'])->toBe('AMBANG')->and($ambang['urutan'][0])->toBe('G')
        ->and($ambang['kategori']['N'])->toBe('Rendah')->and($ambang['kategori']['G'])->toBe('Tinggi');

    $seri = HitungPotensi::hitung(masukanKm(jawabKm(['N' => 5, 'L' => 5])));
    expect($seri['dominan_kode'])->toBe('L N')->and($seri['dasar_dominan'])->toBe('TERTINGGI');

    $tanpa = HitungPotensi::hitung(masukanKm(jawabKm(['N' => 5]), ['fallback' => false]));
    expect($tanpa['dominan'])->toBe([])->and($tanpa['dasar_dominan'])->toBe('KOSONG');
});

it('memasang catatan kualitas jawaban', function () {
    $semua = array_fill_keys(['B', 'L', 'G', 'K', 'M', 'R', 'I', 'N'], 10);
    expect(HitungPotensi::hitung(masukanKm(jawabKm($semua), ['durasi' => 119]))['flag_kualitas'])->toBe(['SERAGAM_YA', 'TERLALU_CEPAT', 'SEMUA_DOMINAN'])
        ->and(HitungPotensi::hitung(masukanKm(jawabKm([]), ['durasi' => 120]))['flag_kualitas'])->toBe(['SERAGAM_TIDAK'])
        ->and(HitungPotensi::hitung(masukanKm(['KM-001' => 1]))['flag_kualitas'])->toBe(['TIDAK_LENGKAP']);
});

it('menurunkan indikasi gaya belajar dari profil KM', function (array $ya, string $harap) {
    expect(HitungPotensi::hitung(masukanKm(jawabKm($ya)))['gaya_belajar'])->toBe($harap);
})->with([
    [['G' => 8, 'K' => 5], 'Visual'],
    [['B' => 9, 'M' => 9, 'K' => 9, 'G' => 2], 'Multi (Auditori & Kinestetik)'],
    [['B' => 5, 'M' => 5, 'K' => 5, 'G' => 5], 'Multi (Visual, Auditori, Kinestetik)'],
    [['N' => 5], ''],
]);

function masukanLikert(array $jawaban, int $durasi = 999): array
{
    return [
        'metode' => 'RERATA_LIKERT', 'skala' => 'LIKERT_4', 'jenis' => 'EQ', 'min_detik' => 80, 'durasi' => $durasi, 'jawaban' => $jawaban, 'kategori' => BAND_UJI,
        'dimensi' => [['kode' => 'KD', 'nama' => 'Kesadaran diri', 'urut' => 1], ['kode' => 'EM', 'nama' => 'Empati', 'urut' => 2]],
        'butir' => [['id' => 'a', 'kode_dimensi' => 'KD', 'arah' => 'POSITIF'], ['id' => 'b', 'kode_dimensi' => 'KD', 'arah' => 'NEGATIF'], ['id' => 'c', 'kode_dimensi' => 'EM', 'arah' => 'POSITIF'], ['id' => 'd', 'kode_dimensi' => 'EM', 'arah' => 'POSITIF']],
    ];
}

it('membalik butir negatif dan menghitung rerata Likert', function () {
    $h = HitungPotensi::hitung(masukanLikert(['a' => 4, 'b' => 2, 'c' => 2, 'd' => 1]));

    expect($h['rerata'])->toBe(['KD' => 3.5, 'EM' => 1.5])->and($h['persen'])->toBe(['KD' => 83.33, 'EM' => 16.67])
        ->and($h['skor_total'])->toBe(50.0)->and($h['dominan'])->toBe(['KD'])->and($h['area_kembang'])->toBe(['EM'])->and($h['flag_kualitas'])->toBe([]);
});

it('menandai pola lurus, tidak konsisten, dan jawaban di luar skala', function () {
    expect(HitungPotensi::hitung(masukanLikert(['a' => 4, 'b' => 4, 'c' => 4, 'd' => 4]))['flag_kualitas'])->toBe(['POLA_LURUS', 'INKONSISTEN'])
        ->and(HitungPotensi::hitung(masukanLikert(['a' => 5, 'b' => 2, 'c' => 3, 'd' => 'x'], 1)))
        ->toMatchArray(['terjawab' => 2, 'flag_kualitas' => ['TIDAK_LENGKAP', 'TERLALU_CEPAT']]);
});

it('menghitung jumlah benar tanpa mengubahnya menjadi IQ', function () {
    $m = ['metode' => 'JUMLAH_BENAR', 'skala' => 'PILIHAN_GANDA', 'jenis' => 'IQ', 'kategori' => BAND_UJI, 'jawaban' => ['1' => 'a', '2' => 'c'],
        'dimensi' => [['kode' => 'P', 'nama' => 'Pola', 'urut' => 1]], 'butir' => [['id' => '1', 'kode_dimensi' => 'P', 'kunci' => 'a'], ['id' => '2', 'kode_dimensi' => 'P', 'kunci' => 'b']]];

    $tanpa = HitungPotensi::hitung($m);
    expect($tanpa['skor_total'])->toBe(1.0)->and($tanpa['persentil'])->toBeNull()->and($tanpa['flag_kualitas'])->toBe(['NORMA_BELUM_ADA']);

    $kecil = HitungPotensi::hitung([...$m, 'norma' => [['skor_mentah' => 1, 'persentil' => 40, 'n_sampel' => 29]]]);
    $cukup = HitungPotensi::hitung([...$m, 'norma' => [['skor_mentah' => 1, 'persentil' => 40, 'n_sampel' => 30]]]);
    expect($kecil['persentil'])->toBeNull()->and($cukup['persentil'])->toBe(40.0)->and($cukup['flag_kualitas'])->toBe([]);
});

it('memeriksa kelengkapan hasil psikolog tanpa menghitungnya', function () {
    $e = fn (array $j) => HitungPotensi::hitung(['metode' => 'EKSTERNAL', 'skala' => 'INPUT_EKSTERNAL', 'jenis' => 'IQ', 'dimensi' => [], 'butir' => [], 'kategori' => [], 'jawaban' => $j]);

    expect($e(['nilai' => 110, 'alat_tes' => 'X', 'psikolog' => 'Y', 'klasifikasi' => 'Z'])['sah'])->toBeTrue()
        ->and(array_keys($e(['nilai' => 161])['galat']))->toBe(['nilai', 'alat_tes', 'psikolog', 'klasifikasi']);
});
