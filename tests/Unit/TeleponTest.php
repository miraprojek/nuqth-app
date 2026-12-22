<?php

use App\Support\Telepon;

it('menormalisasi nomor HP Indonesia ke format 62', function (string $masukan, ?string $hasil) {
    expect(Telepon::normalisasi($masukan))->toBe($hasil);
})->with([
    ['0812-3456-7890', '6281234567890'],
    ['+62 812 3456 7890', '6281234567890'],
    ['6281234567890', '6281234567890'],
    ['812 3456 7890', '6281234567890'],
    ['', null],
]);

it('mempertahankan masukan tidak valid agar validasi menolaknya', function () {
    expect(Telepon::untukValidasi('12'))->not->toMatch(Telepon::POLA)
        ->and(Telepon::untukValidasi(null))->toBeNull()
        ->and(Telepon::untukValidasi('0812 3456 7890'))->toMatch(Telepon::POLA);
});

it('menampilkan nomor 62 dengan awalan 0', function () {
    expect(Telepon::tampil('6281234567890'))->toBe('081234567890')
        ->and(Telepon::tampil('(0352) 000000'))->toBe('(0352) 000000');
});
