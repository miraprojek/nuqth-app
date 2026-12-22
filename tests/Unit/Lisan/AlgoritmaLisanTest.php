<?php

use App\Support\Lisan\PembagiKelompok;
use App\Support\Lisan\PembagiPenguji;
use App\Support\Lisan\RotasiLisan;

/* Tahap 12C-2 (7/11): algoritma murni ujian lisan. */

it('membagi kelompok merata per jenis kelamin dan per kelas', function () {
    $peserta = [];
    foreach (range(1, 23) as $i) {
        $peserta[] = ['id' => $i, 'kelas_id' => $i <= 13 ? 10 : 20, 'jk' => $i % 3 === 0 ? 'P' : 'L'];
    }

    $hasil = PembagiKelompok::bagi($peserta, 5);

    foreach ($hasil as $jk => $kelompok) {
        $ukuran = array_map(count(...), $kelompok);
        expect(max($ukuran) - min($ukuran))->toBeLessThanOrEqual(1);
        foreach ([10, 20] as $kelas) {
            $perKelas = array_map(fn (array $k): int => count(array_filter($k, fn (int $id): bool => ($id <= 13 ? 10 : 20) === $kelas)), $kelompok);
            expect(max($perKelas) - min($perKelas))->toBeLessThanOrEqual(1);
        }
    }

    expect(array_merge(...array_merge(...array_values($hasil))))->toHaveCount(23)
        ->and($hasil['L'])->toHaveCount(4)->and($hasil['P'])->toHaveCount(2);
});

it('memutar kelompok Latin square: tiap kelompok ke tiap pos sekali, tanpa bentrok', function (int $p, int $k) {
    $r = RotasiLisan::susun($p, $k);
    $n = max($p, $k);

    expect($r)->toHaveCount($p * $k);
    foreach (range(0, $k - 1) as $g) {
        expect(collect($r)->where('kelompok', $g)->pluck('pos')->sort()->values()->all())->toBe(range(0, $p - 1));
    }
    foreach (range(0, $n - 1) as $t) {
        $putaran = collect($r)->where('putaran', $t);
        expect($putaran->pluck('pos')->duplicates())->toBeEmpty()->and($putaran->pluck('kelompok')->duplicates())->toBeEmpty();
    }
})->with([[3, 3], [4, 2], [2, 5], [1, 1], [5, 7]]);

it('menyebar putaran ke hari tersedia dan menolak bila slot kurang', function () {
    $hari = ['2026-12-14', '2026-12-15', '2026-12-16', '2026-12-17'];

    expect(RotasiLisan::slot(4, $hari, 2))->toBe([
        ['tanggal' => '2026-12-14', 'sesi_ke' => 1], ['tanggal' => '2026-12-14', 'sesi_ke' => 2],
        ['tanggal' => '2026-12-16', 'sesi_ke' => 1], ['tanggal' => '2026-12-16', 'sesi_ke' => 2],
    ])->and(RotasiLisan::slot(9, $hari, 2))->toBeNull()
        ->and(RotasiLisan::slot(3, $hari, 2))->toHaveCount(3);
});

it('memilih penguji pengampu dan sesama jenis kelamin, satu pos per hari, ketua pertama', function () {
    $calon = [1 => ['jk' => 'L', 'mapel' => [7]], 2 => ['jk' => 'P', 'mapel' => [7]], 3 => ['jk' => 'L', 'mapel' => []], 4 => ['jk' => 'P', 'mapel' => []]];
    $hasil = PembagiPenguji::bagi([
        ['pos' => 1, 'tanggal' => '2026-12-14', 'mapel_id' => 7, 'jk' => 'L', 'butuh' => 2, 'tetap' => []],
        ['pos' => 2, 'tanggal' => '2026-12-14', 'mapel_id' => 7, 'jk' => 'P', 'butuh' => 2, 'tetap' => []],
    ], $calon);

    $pos1 = collect($hasil)->where('pos', 1);
    $pos2 = collect($hasil)->where('pos', 2);
    expect($pos1->firstWhere('ketua', true)['pegawai_id'])->toBe(1)
        ->and($pos2->firstWhere('ketua', true)['pegawai_id'])->toBe(2)
        ->and($pos1->pluck('pegawai_id')->all())->toBe([1, 3])
        ->and($pos2->pluck('pegawai_id')->all())->toBe([2, 4])
        ->and(collect($hasil)->pluck('pegawai_id')->duplicates())->toBeEmpty();
});
