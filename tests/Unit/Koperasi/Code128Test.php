<?php

use App\Support\Koperasi\Code128;

it('menghitung angka periksa Code128 himpunan B', function (string $teks, int $periksa) {
    $nilai = Code128::nilai($teks);

    expect($nilai[0])->toBe(104)->and(end($nilai))->toBe($periksa)->and(count($nilai))->toBe(strlen($teks) + 2);
})->with([
    ['PJJ123C', 55], // contoh umum Code128: himpunan A (mulai 103) = 54, himpunan B (mulai 104) = 55
    ['A', 34],       // 104 + 33 = 137 mod 103
    ['8991234567890', (104 + array_sum(array_map(fn (int $i, string $d): int => ($i + 1) * (16 + (int) $d), array_keys(str_split('8991234567890')), str_split('8991234567890')))) % 103],
]);

it('memakai tabel pola yang sah: 106 pola unik, 11 modul, dan jumlah batang genap', function () {
    $pola = (new ReflectionClass(Code128::class))->getConstant('POLA');

    expect($pola)->toHaveCount(106)->and(array_unique($pola))->toHaveCount(106);

    foreach ($pola as $p) {
        $b = array_map(intval(...), str_split($p));
        expect(array_sum($b))->toBe(11)->and(($b[0] + $b[2] + $b[4]) % 2)->toBe(0);
    }
});

it('menggambar lebar yang benar dan menolak huruf di luar ASCII', function () {
    // zona tenang 20 + (mulai + 2 huruf + periksa) × 11 + berhenti 13
    expect(Code128::svg('AB'))->toContain('viewBox="0 0 77 40"')->toStartWith('<svg')
        ->and(Code128::svg('بر'))->toBeNull()
        ->and(Code128::svg(''))->toBeNull()
        ->and(Code128::svg('<b>"'))->not->toContain('<b>');
});
