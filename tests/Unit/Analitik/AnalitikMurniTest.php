<?php

use App\Enums\Jenjang;
use App\Enums\ProgramTmi;
use App\Enums\TipeRombel;
use App\Queries\Analitik\AnalitikHasilBelajar;
use App\Support\Analitik\HitungEws;
use App\Support\Analitik\IndeksSemester;
use App\Support\Grafik\GrafikSvg;

/* Tahap 12D-1 (6/8): indeks semester, EWS, grafik SVG — murni. */

it('memetakan indeks semester per jalur & program', function () {
    expect(IndeksSemester::dari(TipeRombel::Formal, Jenjang::Smp, 7, 1))->toBe(1)
        ->and(IndeksSemester::dari(TipeRombel::Formal, Jenjang::Smp, 9, 2))->toBe(6)
        ->and(IndeksSemester::dari(TipeRombel::Formal, Jenjang::Smk, 12, 2))->toBe(6)
        ->and(IndeksSemester::dari(TipeRombel::Formal, Jenjang::Sma, 10, 1))->toBe(1)
        ->and(IndeksSemester::dari(TipeRombel::Formal, Jenjang::Smp, 10, 1))->toBeNull()
        ->and(IndeksSemester::dari(TipeRombel::PondokTmi, Jenjang::Tmi, 6, 2, ProgramTmi::Biasa))->toBe(12)
        ->and(IndeksSemester::dari(TipeRombel::PondokTmi, Jenjang::Tmi, 1, 1, ProgramTmi::Intensif))->toBe(1)
        ->and(IndeksSemester::dari(TipeRombel::PondokTmi, Jenjang::Tmi, 3, 2, ProgramTmi::Intensif))->toBe(4)
        ->and(IndeksSemester::dari(TipeRombel::PondokTmi, Jenjang::Tmi, 6, 2, ProgramTmi::Intensif))->toBe(6)
        ->and(IndeksSemester::dari(TipeRombel::PondokTmi, Jenjang::Tmi, 4, 1, ProgramTmi::Intensif))->toBeNull()
        ->and(IndeksSemester::maks(TipeRombel::PondokTmi))->toBe(12)
        ->and(IndeksSemester::maks(TipeRombel::Formal))->toBe(6);
});

it('menghitung EWS merah, kuning, hijau sesuai aturan contoh', function () {
    $aturan = ['turun' => 5, 'mapel_bawah' => 2, 'alpa' => 5];

    expect(HitungEws::nilai(70.0, 80.0, 2, 0, $aturan)['status'])->toBe('merah')
        ->and(HitungEws::nilai(70.0, 80.0, 0, 0, $aturan)['status'])->toBe('kuning')
        ->and(HitungEws::nilai(75.0, 76.0, 7, 7, $aturan))->toMatchArray(['status' => 'kuning', 'alasan' => ['7 mapel di bawah KKM', 'Alpa 7 hari']])
        ->and(HitungEws::nilai(85.0, 80.0, 1, 4, $aturan)['status'])->toBe('hijau')
        ->and(HitungEws::nilai(85.0, null, 0, 0, $aturan)['turun'])->toBeNull();
});

it('menggambar SVG valid dengan teks ter-escape & KKM', function () {
    $svg = GrafikSvg::garis(['Sem 1', 'Sem 2'], [['nama' => 'A<b>', 'nilai' => [70.0, 80.5]]], 70.0);

    expect($svg)->toStartWith('<svg')->toContain('KKM 70', '80,50', 'A&lt;b&gt;')->not->toContain('<b>')
        ->and(GrafikSvg::batang([['label' => 'Fiqh', 'nilai' => 60.0, 'kkm' => 70.0]]))->toContain('#B91C1C', '60,00 ▼')
        ->and(GrafikSvg::radar(['A', 'B'], []))->toContain('Butuh ≥ 3')
        ->and(GrafikSvg::radar(['A', 'B', 'C'], [['nama' => 'x', 'nilai' => [50.0, 60.0, 70.0]]]))->toContain('<polygon')
        ->and(GrafikSvg::distribusi([55.0, 75.0, 75.5, 100.0], 70.0))->toContain('>2<', 'KKM 70')
        ->and(substr_count(GrafikSvg::distribusi([55.0, 75.0], 70.0), '<rect'))->toBe(2 + substr_count(GrafikSvg::distribusi([], 70.0), '<rect'))
        ->and(simplexml_load_string($svg))->not->toBeFalse();
});

it('sumbu batang mulai 50 atau puluhan di bawah nilai terendah; tren satu titik digeser dan semuanya berlabel', function () {
    $batang = GrafikSvg::batang([['label' => 'Nahwu', 'nilai' => 82.0, 'kkm' => 70.0]]);
    expect($batang)->toContain('>50<', '>100<', 'KKM 70')->not->toContain('>40<')
        ->and(GrafikSvg::batang([['label' => 'Nahwu', 'nilai' => 34.0, 'kkm' => 70.0]]))->toContain('>30<')->not->toContain('>20<');

    $satu = GrafikSvg::garis(['Sem 1'], [['nama' => 'Santri', 'nilai' => [74.32]], ['nama' => 'Rombel', 'nilai' => [74.35]]]);
    preg_match_all('/cx="([\d.]+)"/', $satu, $x);
    expect($satu)->toContain('74,32', '74,35')->and(array_unique($x[1]))->toHaveCount(2);
});

it('memetakan rumpun formal dari nama mapel', function (string $nama, string $kelompok, string $rumpun) {
    expect(AnalitikHasilBelajar::rumpun(TipeRombel::Formal, ['nama' => $nama, 'kelompok' => $kelompok]))->toBe($rumpun);
})->with([
    ['Pendidikan Agama Islam', 'umum', 'Agama & Budi Pekerti'],
    ['Bahasa Arab', 'muatan_lokal', 'Bahasa'],
    ['Sejarah Indonesia', 'umum', 'Sosial'],
    ['Pendidikan Pancasila', 'umum', 'Sosial'],
    ['Ilmu Pengetahuan Alam', 'umum', 'Sains'],
    ['PJOK', 'umum', 'Seni & PJOK'],
    ['Basis Data', 'kejuruan', 'Kejuruan'],
    ['Tata Boga', 'muatan_lokal', 'Muatan Lokal'],
]);
