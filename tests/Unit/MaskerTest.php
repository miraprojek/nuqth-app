<?php

use App\Support\Masker;

it('memasking nomor HP dengan 4 digit awal dan 3 digit akhir', function (string $input, string $expected) {
    expect(Masker::phone($input))->toBe($expected);
})->with([
    ['08123456789', '0812****789'],
    ['6281234567890', '6281******890'],
    ['12345', '*****'],
]);

it('membiarkan nomor kosong', function () {
    expect(Masker::phone(null))->toBeNull()
        ->and(Masker::phone(''))->toBe('');
});

it('mengenali kunci flatten seperti pondok.telepon', function () {
    expect(Masker::payload(['pondok.telepon' => '08123456789', 'wali.password' => 'x', 'pondok.nama' => 'PP']))
        ->toBe(['pondok.telepon' => '0812****789', 'wali.password' => Masker::HIDDEN, 'pondok.nama' => 'PP']);
});

it('menyembunyikan rahasia dan memasking HP secara rekursif', function () {
    $masked = Masker::payload([
        'nama' => 'Ahmad',
        'password' => 'rahasia',
        'api_token' => 'abc',
        'nik' => '3502010101010001',
        'no_hp' => '08123456789',
        'wali' => ['phone' => '6281234567890', 'teknik' => 'tetap'],
    ]);

    expect($masked)->toBe([
        'nama' => 'Ahmad',
        'password' => Masker::HIDDEN,
        'api_token' => Masker::HIDDEN,
        'nik' => Masker::HIDDEN,
        'no_hp' => '0812****789',
        'wali' => ['phone' => '6281******890', 'teknik' => 'tetap'],
    ]);
});
