<?php

use App\Support\Ujian\PembagiPengawas;
use App\Support\Ujian\PenataKursi;

/* Tahap 12C-2 (4/11): Smart Seating dan Fair-Load pengawas, tanpa DB. */

function ruangKursiUji(int $id, int $baris, int $kolom, ?string $jk = null, bool $manual = false): array
{
    return ['id' => $id, 'kolom' => $kolom, 'kosong' => range(1, $baris * $kolom), 'jk' => $jk, 'manual' => $manual];
}

function pesertaKursiUji(int $id, string $jk, int $kelas, int $tingkat = 7): array
{
    return ['id' => $id, 'jk' => $jk, 'kelas' => $kelas, 'tingkat' => $tingkat, 'urut' => sprintf('%03d', $id)];
}

it('memilih titik potong L/P yang tidak menyisakan peserta dan menghormati ruang bertanda manual', function () {
    $peserta = [...array_map(fn (int $i) => pesertaKursiUji($i, 'L', 1), range(1, 7)), ...array_map(fn (int $i) => pesertaKursiUji($i, 'P', 1), range(8, 10))];
    $ruang = [ruangKursiUji(1, 2, 2), ruangKursiUji(2, 2, 2), ruangKursiUji(3, 2, 2)];

    $hasil = (new PenataKursi)->tata($ruang, $peserta, 'absen', true);
    expect($hasil['jk'])->toBe([1 => 'L', 2 => 'L', 3 => 'P'])->and($hasil['sisa'])->toBe(0)->and($hasil['kursi'])->toHaveCount(10);

    $ruang[0] = ruangKursiUji(1, 2, 2, 'P', manual: true);
    $hasil = (new PenataKursi)->tata($ruang, $peserta, 'absen', true);
    expect($hasil['jk'])->toBe([1 => 'P', 2 => 'L', 3 => 'L'])->and($hasil['sisa'])->toBe(0);

    foreach ($hasil['kursi'] as $id => [$r]) {
        expect($hasil['jk'][$r])->toBe($id <= 7 ? 'L' : 'P');
    }
});

it('pola silang kelas tidak menempatkan teman sekelas bersebelahan selama antrean lain masih ada', function () {
    $peserta = [...array_map(fn (int $i) => pesertaKursiUji($i, 'L', 1), range(1, 6)), ...array_map(fn (int $i) => pesertaKursiUji($i, 'L', 2), range(7, 12))];
    $hasil = (new PenataKursi)->tata([ruangKursiUji(1, 3, 4)], $peserta, 'silang_kelas', false);
    $denah = [];

    foreach ($hasil['kursi'] as $id => [, $no]) {
        $denah[$no] = $id <= 6 ? 1 : 2;
    }

    foreach ($denah as $no => $kelas) {
        if (($no - 1) % 4 !== 0) {
            expect($denah[$no - 1])->not->toBe($kelas);
        }
    }

    $acak = fn (int $benih) => (new PenataKursi)->tata([ruangKursiUji(1, 3, 4)], $peserta, 'acak', false, $benih)['kursi'];
    expect($acak(7))->toBe($acak(7))->and($acak(7))->not->toBe($acak(8));
});

it('membagi pengawas merata, menghindari pengampu, jam sibuk, dan batas harian', function () {
    $jam = fn (string $t) => strtotime("2026-12-14 {$t}");
    $slot = [];

    foreach ([1, 2] as $sesi) {
        $slot[] = ['kunci' => "2026-12-14|{$sesi}", 'tanggal' => '2026-12-14', 'mulai' => $jam($sesi === 1 ? '07:30' : '09:30'), 'selesai' => $jam($sesi === 1 ? '09:00' : '11:00'),
            'ruang' => [['id' => 1, 'perlu' => 1, 'hindari' => [10]], ['id' => 2, 'perlu' => 1, 'hindari' => []]], 'cadangan' => 1];
    }

    $hasil = (new PembagiPengawas)->bagi($slot, [10, 11, 12, 13], [13 => [[$jam('07:00'), $jam('08:00')]]], maksSesiHari: 2);
    $tugas = $hasil['tugas'];

    expect($hasil['kurang'])->toBe([])->and($tugas)->toHaveCount(6)
        ->and(array_filter($tugas, fn (array $t) => $t['ruang'] === 1 && $t['pegawai'] === 10))->toBe([])
        ->and(array_filter($tugas, fn (array $t) => $t['slot'] === '2026-12-14|1' && $t['pegawai'] === 13))->toBe([])
        ->and(PembagiPengawas::selisih($tugas, [10, 11, 12, 13]))->toBeLessThanOrEqual(1);

    $sempit = (new PembagiPengawas)->bagi($slot, [11], [], maksSesiHari: 1);
    expect($sempit['tugas'])->toHaveCount(1)->and($sempit['kurang'])->toHaveCount(5);
});
