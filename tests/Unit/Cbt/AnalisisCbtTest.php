<?php

use App\Enums\JenisSoal;
use App\Support\Cbt\AnalisisCbt;

/** @param  list<list<int|null>>  $skor  baris peserta × kolom soal (0/1)
 * @param  array<int, string>  $pilih  jawaban soal 1 per peserta */
function analisisUji(array $skor, array $pilih = []): array
{
    $soal = array_map(fn (int $i): array => ['id' => $i, 'nomor' => $i, 'jenis' => JenisSoal::Pg, 'opsi' => ['A', 'B', 'C'], 'kunci' => ['A']], range(1, count($skor[0])));
    $peserta = [];

    foreach ($skor as $n => $baris) {
        $butir = [];

        foreach ($baris as $i => $s) {
            $butir[$i + 1] = ['skor' => $s === null ? null : (float) $s, 'maks' => 1.0, 'jawaban' => $pilih[$n] ?? ($s ? 'A' : 'B')];
        }

        $peserta[] = ['nilai' => (float) array_sum($baris), 'butir' => $butir];
    }

    return AnalisisCbt::hitung($soal, $peserta);
}

it('P dan D dengan kelompok separuh saat peserta di bawah 30', function () {
    // Nilai total 3, 2, 1, 0: atas = dua pertama, bawah = dua terakhir.
    $h = analisisUji([[1, 1, 1], [1, 1, 0], [0, 1, 0], [0, 0, 0]]);

    expect($h['peserta'])->toBe(4)
        ->and($h['butir'][0])->toMatchArray(['p' => 0.5, 'kesukaran' => 'Sedang', 'd' => 1.0, 'pembeda' => 'Sangat baik', 'rekomendasi' => 'Diterima'])
        ->and($h['butir'][1])->toMatchArray(['p' => 0.75, 'kesukaran' => 'Mudah', 'd' => 0.5, 'rekomendasi' => 'Diterima, tinjau kesukaran'])
        ->and($h['butir'][2])->toMatchArray(['p' => 0.25, 'kesukaran' => 'Sukar', 'd' => 0.5]);
});

it('kelompok 27% dipakai mulai 30 peserta', function () {
    // 30 peserta: 8 teratas (27%) benar, sisanya salah pada soal 1; soal 2 hanya penentu urutan.
    $skor = array_map(fn (int $i): array => [$i < 8 ? 1 : 0, $i < 15 ? 1 : 0], range(0, 29));

    expect(analisisUji($skor)['butir'][0])->toMatchArray(['n' => 30, 'p' => 0.27, 'd' => 1.0])
        ->and(analisisUji(array_slice($skor, 0, 29))['butir'][0]['d'])->toBe(0.57); // 14 atas: 8/14
});

it('pengecoh efektif bila dipilih minimal 5% dan kunci tidak dihitung pengecoh', function () {
    $pilih = [...array_fill(0, 15, 'A'), ...array_fill(0, 5, 'B')];
    $butir = analisisUji(array_map(fn (string $p): array => [$p === 'A' ? 1 : 0], $pilih), $pilih)['butir'][0];

    expect(array_column($butir['pengecoh'], 'efektif', 'k'))->toBe(['A' => true, 'B' => true, 'C' => false])
        ->and($butir['pengecoh'][1])->toMatchArray(['jumlah' => 5, 'persen' => 25.0, 'kunci' => false]);
});

it('alfa Cronbach hanya bila set soal sama dan semua sudah dinilai', function () {
    // Ragam butir 1/3, 1/4, 1/4; ragam total 5/3 → 3/2 × (1 − (5/6)/(5/3)) = 0,75.
    expect(analisisUji([[1, 1, 1], [1, 1, 0], [0, 1, 0], [0, 0, 0]])['reliabilitas'])->toBe(0.75)
        ->and(analisisUji([[1, 1], [1, null], [0, 0]])['reliabilitas'])->toBeNull()
        ->and(analisisUji([[1, 1], [1, 1]])['reliabilitas'])->toBeNull();

    $beda = AnalisisCbt::hitung([], [['nilai' => 1, 'butir' => [1 => ['skor' => 1.0, 'maks' => 1.0, 'jawaban' => 'A']]], ['nilai' => 0, 'butir' => [2 => ['skor' => 0.0, 'maks' => 1.0, 'jawaban' => 'B']]]]);
    expect($beda['reliabilitas'])->toBeNull();
});

it('rekomendasi mengikuti tabel §10', function (?float $p, ?float $d, string $hasil) {
    expect(AnalisisCbt::rekomendasi($p, $d))->toBe($hasil);
})->with([
    [null, null, 'Belum bisa dianalisis'], [0.5, null, 'Belum bisa dianalisis'], [0.5, -0.1, 'Ganti soal'], [0.5, 0.19, 'Revisi soal'],
    [0.29, 0.4, 'Diterima, tinjau kesukaran'], [0.71, 0.4, 'Diterima, tinjau kesukaran'], [0.3, 0.2, 'Diterima'], [0.7, 0.2, 'Diterima'],
]);

it('satu peserta belum cukup untuk daya pembeda', function () {
    expect(analisisUji([[1, 0]])['butir'][0])->toMatchArray(['p' => 1.0, 'd' => null, 'rekomendasi' => 'Belum bisa dianalisis']);
});
