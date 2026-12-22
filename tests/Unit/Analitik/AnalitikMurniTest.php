<?php

use App\Enums\Jenjang;
use App\Enums\ProgramTmi;
use App\Enums\TipeRombel;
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
        ->and(IndeksSemester::dari(TipeRombel::PondokTmi, Jenjang::Tmi, 3, 2, ProgramTmi::Intensif))->toBe(6)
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

    expect($svg)->toStartWith('<svg')->toContain('KKM 70', '80.5', 'A&lt;b&gt;')->not->toContain('<b>')
        ->and(GrafikSvg::batang([['label' => 'Fiqh', 'nilai' => 60.0, 'kkm' => 70.0]]))->toContain('#B91C1C', '60 ▼')
        ->and(GrafikSvg::radar(['A', 'B'], []))->toContain('Butuh ≥ 3')
        ->and(GrafikSvg::radar(['A', 'B', 'C'], [['nama' => 'x', 'nilai' => [50.0, 60.0, 70.0]]]))->toContain('<polygon')
        ->and(GrafikSvg::distribusi([55.0, 75.0, 75.5, 100.0], 70.0))->toContain('>2<', 'KKM 70')
        ->and(simplexml_load_string($svg))->not->toBeFalse();
});
