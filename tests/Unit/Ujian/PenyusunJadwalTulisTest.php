<?php

use App\Support\Ujian\PenyusunJadwalTulis;

/* Tahap 12C-2 (3/11): penyusun jadwal ujian tulis berbobot kesukaran. */

/** @return list<array{tanggal: string, sesi: int}> */
function slotTulisUji(int $hari, int $sesi = 2): array
{
    $slot = [];

    for ($h = 1; $h <= $hari; $h++) {
        for ($s = 1; $s <= $sesi; $s++) {
            $slot[] = ['tanggal' => sprintf('2026-12-%02d', 13 + $h), 'sesi' => $s];
        }
    }

    return $slot;
}

it('menyebar mapel berat ke hari berbeda dan memilih sesi pagi', function () {
    $butir = [
        ['kunci' => 'NAHWU', 'bobot' => 3, 'rombel' => [1]],
        ['kunci' => 'SHARF', 'bobot' => 3, 'rombel' => [1]],
        ['kunci' => 'MTK', 'bobot' => 3, 'rombel' => [1]],
        ['kunci' => 'SBK', 'bobot' => 1, 'rombel' => [1]],
    ];

    $hasil = (new PenyusunJadwalTulis)->susun($butir, [], slotTulisUji(3));
    $hariBerat = array_map(fn (string $k): string => $hasil['tempat'][$k]['tanggal'], ['NAHWU', 'SHARF', 'MTK']);

    expect($hasil['gagal'])->toBe([])
        ->and(array_unique($hariBerat))->toHaveCount(3)
        ->and(array_unique(array_map(fn (string $k): int => $hasil['tempat'][$k]['sesi'], ['NAHWU', 'SHARF', 'MTK'])))->toBe([0 => 1]);
});

it('tidak menaruh dua butir pada sesi yang sama bila rombelnya berbagi santri', function () {
    // Rombel 1 (pondok) dan 2 (formal) berbagi santri; rombel 3 berdiri sendiri.
    $butir = [
        ['kunci' => 'FIQIH-4', 'bobot' => 2, 'rombel' => [1]],
        ['kunci' => 'MTK-X', 'bobot' => 2, 'rombel' => [2]],
        ['kunci' => 'BIO-X', 'bobot' => 2, 'rombel' => [3]],
    ];

    $hasil = (new PenyusunJadwalTulis)->susun($butir, [1 => [2], 2 => [1]], slotTulisUji(1, 2));

    expect($hasil['gagal'])->toBe([])
        ->and($hasil['tempat']['FIQIH-4'])->not->toBe($hasil['tempat']['MTK-X']);
});

it('menghormati batas sesi harian, slot terblokir, dan butir terkunci', function () {
    $butir = [
        ['kunci' => 'A', 'bobot' => 2, 'rombel' => [1]],
        ['kunci' => 'B', 'bobot' => 2, 'rombel' => [1]],
        ['kunci' => 'C', 'bobot' => 2, 'rombel' => [1]],
    ];
    $terkunci = ['A' => ['tanggal' => '2026-12-15', 'sesi' => 2]];

    $hasil = (new PenyusunJadwalTulis)->susun($butir, [], slotTulisUji(2, 2), $terkunci, [1 => ['2026-12-14|1']], 1);

    // Hari 1 sesi 1 terblokir CBT, hari 2 sudah berisi A (terkunci) dan batas 1 sesi/hari → hanya satu butir lagi yang muat.
    expect($hasil['tempat'])->not->toHaveKey('A')
        ->and($hasil['tempat'])->toHaveCount(1)
        ->and(array_values($hasil['tempat'])[0])->toBe(['tanggal' => '2026-12-14', 'sesi' => 2])
        ->and($hasil['gagal'])->toHaveCount(1);
});

it('memindahkan satu penghalang bila jalan buntu', function () {
    // Satu hari, dua sesi. Rakus: U & V di sesi 1, W di sesi 2, T buntu. T hanya muat bila V dipindah ke sesi 2.
    $butir = [
        ['kunci' => 'U', 'bobot' => 3, 'rombel' => [1]],
        ['kunci' => 'V', 'bobot' => 3, 'rombel' => [2]],
        ['kunci' => 'W', 'bobot' => 1, 'rombel' => [1, 3]],
        ['kunci' => 'T', 'bobot' => 1, 'rombel' => [2, 3]],
    ];

    $hasil = (new PenyusunJadwalTulis)->susun($butir, [], slotTulisUji(1, 2));
    $sesi = array_map(fn (array $s): int => $s['sesi'], $hasil['tempat']);

    expect($hasil['gagal'])->toBe([])
        ->and($sesi['U'])->not->toBe($sesi['W'])
        ->and($sesi['V'])->not->toBe($sesi['T'])
        ->and($sesi['W'])->not->toBe($sesi['T']);
});

it('deterministik untuk masukan yang sama dan melaporkan yang tidak muat', function () {
    $butir = array_map(fn (int $i): array => ['kunci' => "M{$i}", 'bobot' => 1 + $i % 3, 'rombel' => [1]], range(1, 7));

    $a = (new PenyusunJadwalTulis)->susun($butir, [], slotTulisUji(3, 2));
    $b = (new PenyusunJadwalTulis)->susun(array_reverse($butir), [], slotTulisUji(3, 2));

    expect($a)->toBe($b)->and($a['tempat'])->toHaveCount(6)->and($a['gagal'])->toHaveCount(1);
});
