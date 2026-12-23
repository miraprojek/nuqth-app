<?php

use App\Support\Potensi\AutoGrouping;
use App\Support\Potensi\HitungPotensi;
use App\Support\Potensi\Mulberry32;
use App\Support\Potensi\StatistikPotensi;
use App\Support\Potensi\SusunNarasiKm;

function narasiKm(array $ya, array $ganti = [], ?array $rata = null, string $nama = 'Muhammad Rizki Pratama'): array
{
    $d = dataKm();
    $dimensi = [];

    foreach ($d['dimensi'] as $x) {
        if ($x['instrumen_id'] === 'KM' && $x['aktif']) {
            $dimensi[$x['kode']] = ['nama' => $x['nama'], 'deskripsi' => $x];
        }
    }

    return SusunNarasiKm::susun(HitungPotensi::hitung(masukanKm(jawabKm($ya), $ganti)), $dimensi, [
        'template' => $d['narasi']['template'], 'arketipe' => $d['narasi']['kombinasi'], 'flag' => $d['narasi']['flag_label'], 'disclaimer' => 'Bukan tes IQ.',
    ], $nama, $rata);
}

it('menyusun narasi untuk satu dominan', function () {
    $n = narasiKm(['L' => 8, 'N' => 6, 'B' => 2], rata: ['L' => 60.0, 'N' => 55.0]);

    expect($n['paragraf']['ringkasan'])->toContain('Muhammad Rizki Pratama')->toContain('kecerdasan Logika.')
        ->and($n['label_profil'])->toBe('Unggul Logika')
        ->and($n['paragraf']['kombinasi'])->toContain(dataKm()['narasi']['kombinasi']['LN']['label'])
        ->and($n['paragraf']['posisi'])->toContain('Logika (+20 poin)')->not->toContain('Naturalis')
        ->and($n['paragraf']['penutup'])->toContain('Ananda Rizki')
        ->and($n['paragraf'])->not->toHaveKey('kualitas')
        ->and(array_column($n['rekomendasi'], 'kode'))->toBe(['L'])
        ->and($n['disclaimer'])->toBe('Bukan tes IQ.');
});

it('menyusun narasi untuk banyak dominan dan memberi label arketipe', function () {
    $n = narasiKm(['L' => 9, 'N' => 8, 'B' => 7, 'G' => 7, 'K' => 7]);

    expect($n['paragraf']['ringkasan'])->toContain('multi-potensi')->toContain('5 kecerdasan')
        ->and(substr_count($n['paragraf']['intensitas'], 'berada pada kategori'))->toBe(4)
        ->and($n['label_profil'])->toBe(dataKm()['narasi']['kombinasi']['LN']['label'])
        ->and($n['rekomendasi'])->toHaveCount(3);
});

it('menyusun narasi di bawah ambang, kosong, dan bercatatan kualitas', function () {
    expect(narasiKm(['M' => 5, 'I' => 3])['paragraf']['ringkasan'])->toContain('belum mencapai batas dominan (70%)')
        ->and(narasiKm(['M' => 5], ['durasi' => 10])['paragraf']['kualitas'])->toContain('waktu pengerjaan yang sangat singkat');

    $kosong = narasiKm([]);
    expect($kosong['paragraf']['ringkasan'])->toContain('belum menunjukkan')->and($kosong['label_profil'])->toBeNull()->and($kosong['rekomendasi'])->toBe([])
        ->and($kosong['paragraf']['kualitas'])->toContain('"Tidak"');
});

it('tidak menyisakan placeholder dan melewati nama depan Muhammad', function () {
    expect(implode(' ', narasiKm(['L' => 9, 'G' => 8, 'K' => 7], rata: ['L' => 10.0])['paragraf']))->not->toMatch('/\{\w+\}/')
        ->and(SusunNarasiKm::panggilan('Muh. Fauzan'))->toBe('Fauzan')->and(SusunNarasiKm::panggilan('M. Ali'))->toBe('Ali')
        ->and(SusunNarasiKm::panggilan('Muhammad'))->toBe('Muhammad')->and(SusunNarasiKm::panggilan('Aisyah Putri'))->toBe('Aisyah');
});

it('menghasilkan deret mulberry32 yang sama dengan JavaScript', function (int $seed, array $harap) {
    $r = new Mulberry32($seed);
    expect(array_map(fn () => (int) ($r->acak() * 4294967296), range(1, 3)))->toBe($harap);
})->with([
    [1, [2693262067, 11749833, 2265367787]], [42, [2581720956, 1925393290, 3661312704]],
    [20261223, [303516137, 4029209327, 129848034]], [4294967295, [3850105811, 813802916, 3073704848]],
]);

function siswaUji(int $n): array
{
    $kode = ['B', 'L', 'G', 'K'];
    $r = new Mulberry32(7);

    return array_map(function (int $i) use ($kode, $r): array {
        $persen = [];

        foreach ($kode as $k) {
            $persen[$k] = $r->indeks(11) * 10;
        }

        $urutan = $kode;
        usort($urutan, fn ($a, $b) => $persen[$b] <=> $persen[$a]);

        return ['id' => $i, 'jk' => $i % 2 ? 'L' : 'P', 'persen' => $persen, 'urutan' => $urutan];
    }, range(1, $n));
}

it('membagi kelompok heterogen secara deterministik dan seimbang', function () {
    $s = siswaUji(23);
    $a = AutoGrouping::heterogen($s, ['B', 'L', 'G', 'K'], 5, 99);
    $ukuran = array_map(fn ($g) => count($g['anggota']), $a['kelompok']);

    expect(AutoGrouping::heterogen($s, ['B', 'L', 'G', 'K'], 5, 99))->toBe($a)
        ->and(collect($a['kelompok'])->pluck('anggota')->flatten()->sort()->values()->all())->toBe(range(1, 23))
        ->and(max($ukuran) - min($ukuran))->toBeLessThanOrEqual(1)
        ->and($a['skor_keseimbangan'])->toBeGreaterThan(70)->toBeLessThanOrEqual(100);
});

it('membagi kelompok homogen menurut kapasitas', function () {
    $orang = fn (int $id, array $persen) => ['id' => $id, 'jk' => 'L', 'persen' => $persen, 'urutan' => array_keys($persen)];
    $s = [$orang(1, ['B' => 90, 'L' => 50]), $orang(2, ['B' => 80, 'L' => 70]), $orang(3, ['B' => 70, 'L' => 60]), $orang(4, ['L' => 90, 'B' => 10])];
    $h = AutoGrouping::homogen($s, ['B' => 'Berbahasa', 'L' => 'Logika'], null, 2);

    expect($h['kelompok'][0]['anggota'])->toBe([1, 2])->and($h['kelompok'][1]['anggota'])->toBe([4, 3])->and($h['persen_teratas'])->toBe(75)
        ->and(AutoGrouping::homogen($s, ['B' => 'Berbahasa', 'L' => 'Logika'], 1, 2)['tanpa_kelompok'])->toHaveCount(2);
});

it('menghitung persentil, KR-20, dan korelasi butir sesuai hitungan tangan', function () {
    expect(StatistikPotensi::persentil([10, 20, 20, 40], 20))->toBe(50.0)->and(StatistikPotensi::persentil([], 5))->toBeNull();

    // 4 responden × 3 butir: p = .75, .5, .25 → Σpq = .625; skor 3,2,1,0 → ragam 1,25; KR-20 = 1,5 × (1 − ,5) = ,75.
    $d = StatistikPotensi::dimensi([[1, 1, 1], [1, 1, 0], [1, 0, 0], [0, 0, 0]]);
    expect($d['kr20'])->toBe(0.75)->and($d['tafsir'])->toBe('Data belum cukup')->and($d['butir'][0]['p'])->toBe(0.75);

    expect(StatistikPotensi::tafsir(0.8, 10))->toBe('Sangat baik')->and(StatistikPotensi::tafsir(0.7, 10))->toBe('Baik')
        ->and(StatistikPotensi::tafsir(0.6, 10))->toBe('Cukup')->and(StatistikPotensi::tafsir(0.59, 10))->toBe('Perlu ditinjau')
        ->and(StatistikPotensi::korelasi([1, 2, 3], [2, 4, 6]))->toBe(1.0)->and(StatistikPotensi::korelasi([1, 1], [0, 1]))->toBeNull();
});

it('menandai butir berdaya beda rendah pada data yang cukup', function () {
    $m = array_map(fn (int $i) => [$i > 5 ? 1 : 0, $i > 5 ? 1 : 0, $i % 2], range(1, 10));
    $b = StatistikPotensi::dimensi($m)['butir'];

    expect($b[2]['catatan'])->toBe('daya beda rendah')->and($b[0]['catatan'])->toBe('');
});
