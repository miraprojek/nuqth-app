<?php

use App\Models\KartuRfid;
use App\Support\Geo;
use App\Support\Wajah\Pencocok;

it('menghitung jarak haversine dengan wajar', function () {
    expect(Geo::jarak(-7.8687, 111.4621, -7.8687, 111.4621))->toBe(0.0)
        // ±0,001° lintang ≈ 111 m
        ->and(Geo::jarak(-7.8687, 111.4621, -7.8697, 111.4621))->toBeGreaterThan(105.0)->toBeLessThan(116.0)
        // Ponorogo → Madiun ±26 km
        ->and(Geo::jarak(-7.8687, 111.4621, -7.6298, 111.5239) / 1000)->toBeGreaterThan(25.0)->toBeLessThan(28.0);
});

it('mengukur jarak wajah Euclid dan menolak vektor datar', function () {
    $a = array_fill(0, 128, 0.0);
    $b = array_fill(0, 128, 0.0);
    $b[0] = 0.3;
    $b[1] = 0.4;

    expect(Pencocok::jarak($a, $b))->toEqualWithDelta(0.5, 1e-9)
        ->and(Pencocok::bermakna($a))->toBeFalse()
        ->and(Pencocok::bermakna(array_fill(0, 128, 0.05)))->toBeTrue()
        ->and(Pencocok::normalisasi(['1.23456789', 2]))->toBe([1.234568, 2.0]);
});

it('menormalkan UID kartu RFID dan menolak yang tidak sah', function (mixed $mentah, ?string $harapan) {
    expect(KartuRfid::normalisasiUid($mentah))->toBe($harapan);
})->with([
    'titik dua' => ['04:a1:b2:c3', '04A1B2C3'],
    'spasi & strip' => [' 04 a1-b2 c3 ', '04A1B2C3'],
    'bukan heksa' => ['ZZ12', null],
    'terlalu pendek' => ['0A1', null],
    'bukan string' => [null, null],
]);
