<?php

use App\Support\Bahasa\AngkaArab;
use App\Support\Bahasa\SkalaPredikat;
use App\Support\Bahasa\Terbilang;
use App\Support\Dokumen\FontArab;
use App\Support\Waktu\Hijriah;
use Carbon\CarbonImmutable;

it('mengeja angka rapor dalam bahasa Indonesia', function (int|float|string $angka, int $desimal, string $teks) {
    expect(Terbilang::dari($angka, $desimal))->toBe($teks);
})->with([
    [0, 0, 'Nol'],
    [11, 0, 'Sebelas'],
    [19, 0, 'Sembilan Belas'],
    [85, 0, 'Delapan Puluh Lima'],
    [100, 0, 'Seratus'],
    [2312, 0, 'Dua Ribu Tiga Ratus Dua Belas'],
    [1001, 0, 'Seribu Satu'],
    [79.72, 2, 'Tujuh Puluh Sembilan Koma Tujuh Dua'],
    [71.9, 2, 'Tujuh Puluh Satu Koma Sembilan'],
    [80.0, 2, 'Delapan Puluh'],
    ['1250000', 0, 'Satu Juta Dua Ratus Lima Puluh Ribu'],
]);

it('mengubah angka Latin ke Arab-Indic', function () {
    expect(AngkaArab::dari(79.72))->toBe('٧٩٫٧٢')
        ->and(AngkaArab::dari(2312))->toBe('٢٣١٢')
        ->and(AngkaArab::dari(80, 2))->toBe('٨٠٫٠٠')
        ->and(AngkaArab::dari(null))->toBe('');
});

it('memetakan predikat tiga bahasa dan poin', function (float $nilai, string $huruf, string $id, string $ar, string $en, float $poin) {
    $p = SkalaPredikat::untuk($nilai);

    expect($p['huruf'])->toBe($huruf)->and($p['id'])->toBe($id)->and($p['ar'])->toBe($ar)
        ->and($p['en'])->toBe($en)->and($p['poin'])->toBe($poin);
})->with([
    [95, 'A', 'Sangat Baik', 'ممتاز', 'Excellent', 4.0],
    [80, 'B', 'Baik', 'جيد جدا', 'Very Good', 3.0],
    [71.9, 'C', 'Cukup', 'جيد', 'Good', 2.0],
    [60, 'D', 'Kurang', 'مقبول', 'Poor', 1.0],
    [42, 'E', 'Sangat Kurang', 'راسب', 'Fail', 0.0],
]);

it('menghitung IPS dari rata-rata poin dan menyusun legenda', function () {
    // 13 mapel B (3) + 12 mapel C (2) → 63/25 = 2,52 (pola contoh rapor Inggris).
    $nilai = [...array_fill(0, 13, 84.0), ...array_fill(0, 12, 74.0)];

    expect(SkalaPredikat::ips($nilai))->toBe(2.52)
        ->and(SkalaPredikat::ips([]))->toBeNull();

    $legenda = SkalaPredikat::legenda();
    expect($legenda)->toHaveCount(5)
        ->and($legenda[0])->toMatchArray(['huruf' => 'A', 'min' => 90.0, 'maks' => 100.0])
        ->and($legenda[1]['maks'])->toBe(89.99);
});

it('mengonversi Hijriah ke Masehi bolak-balik', function () {
    foreach (['2026-12-22', '2025-03-01', '2027-07-10', '2024-02-29'] as $tgl) {
        $t = CarbonImmutable::parse($tgl);
        $h = Hijriah::dari($t);

        expect(Hijriah::keMasehi($h['hari'], $h['bulan'], $h['tahun'])->toDateString())->toBe($tgl);
    }

    expect(Hijriah::BULAN_ARAB[9])->toBe('رمضان');
});

it('font Arab PDF jatuh ke Amiri bila Traditional Arabic tidak ada, dan memakai folder konfigurasi bila ada', function () {
    $dir = storage_path('framework/testing/font-'.uniqid());
    mkdir($dir, 0777, true);
    config(['nuqth.pdf.font_arab_dir' => $dir]);
    FontArab::lupakan();

    $berkas = FontArab::berkas();
    if (! $berkas['tradisional']) {
        expect($berkas['nama'])->toBe('Amiri')->and($berkas['regular'])->toEndWith('Amiri-Arabic-Regular.ttf');
    }

    copy(resource_path('fonts/Amiri-Arabic-Regular.ttf'), $dir.'/trado.ttf');
    FontArab::lupakan();
    $berkas = FontArab::berkas();

    expect($berkas['tradisional'])->toBeTrue()
        ->and($berkas['nama'])->toBe('Traditional Arabic')
        ->and($berkas['regular'])->toBe(str_replace('\\', '/', $dir).'/trado.ttf')
        ->and($berkas['bold'])->toBe($berkas['regular']);

    unlink($dir.'/trado.ttf');
    rmdir($dir);
    FontArab::lupakan();
});
