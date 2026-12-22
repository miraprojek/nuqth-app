<?php

use App\Support\Ujian\PembagiTugas;

it('membagi tugas merata dan melewati yang sudah bertugas kecuali boleh rangkap', function () {
    $calon = [1 => 'L', 2 => 'L', 3 => 'P', 4 => 'P'];
    $hasil = PembagiTugas::bagi([
        ['tugas' => 10, 'tanggal' => '2026-12-14', 'butuh' => 2, 'jk' => null, 'rangkap' => false, 'tetap' => []],
        ['tugas' => 11, 'tanggal' => '2026-12-14', 'butuh' => 1, 'jk' => 'P', 'rangkap' => false, 'tetap' => []],
        ['tugas' => 10, 'tanggal' => '2026-12-15', 'butuh' => 2, 'jk' => null, 'rangkap' => false, 'tetap' => [1]],
        ['tugas' => 12, 'tanggal' => '2026-12-15', 'butuh' => 1, 'jk' => null, 'rangkap' => true, 'tetap' => []],
    ], $calon, ['2026-12-14' => [4]]);

    $per = fn (int $t, string $d) => array_column(array_filter($hasil, fn ($h) => $h['tugas'] === $t && $h['tanggal'] === $d), 'pegawai_id');

    // Hari 1: putri (4) sibuk mengawas → tugas putri ke 3; dua tugas umum ke 1 & 2.
    expect($per(11, '2026-12-14'))->toBe([3])->and($per(10, '2026-12-14'))->toEqualCanonicalizing([1, 2]);
    // Hari 2: 1 tetap; tambahan ke 4 (beban terkecil); tugas rangkap boleh mengambil yang sudah bertugas.
    expect($per(10, '2026-12-15'))->toBe([4])->and($per(12, '2026-12-15'))->toHaveCount(1);

    $beban = array_count_values(array_column($hasil, 'pegawai_id')) + [1 => 0];
    $beban[1]++; // tetap
    expect(max($beban) - min($beban))->toBeLessThanOrEqual(1);
});

it('berhenti tanpa memaksa bila calon tidak cukup', function () {
    expect(PembagiTugas::bagi([['tugas' => 1, 'tanggal' => '2026-12-14', 'butuh' => 3, 'jk' => 'L', 'rangkap' => false, 'tetap' => []]], [1 => 'L', 2 => 'P']))
        ->toBe([['tugas' => 1, 'tanggal' => '2026-12-14', 'pegawai_id' => 1]]);
});
