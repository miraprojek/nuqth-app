<?php

use App\Enums\JenisSoal;
use App\Models\Soal;
use App\Support\Cbt\UrutanBeku;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** @return list<Soal> 4 objektif + 2 esai berselang */
function soalAcak(): array
{
    $pg = [['k' => 'A', 't' => 'a'], ['k' => 'B', 't' => 'b'], ['k' => 'C', 't' => 'c'], ['k' => 'D', 't' => 'd']];
    $jodoh = ['kiri' => [['k' => '1', 't' => 'x']], 'kanan' => array_map(fn (string $k): array => ['k' => $k, 't' => $k], ['a', 'b', 'c', 'd', 'e', 'f'])];
    $isi = [[JenisSoal::Pg, $pg], [JenisSoal::Esai, null], [JenisSoal::PgKompleks, $pg], [JenisSoal::Menjodohkan, $jodoh], [JenisSoal::Esai, null], [JenisSoal::Bs, [['k' => '1', 't' => 'p']]]];

    return array_map(fn (int $i): Soal => (new Soal)->forceFill(['id' => $i + 1, 'jenis' => $isi[$i][0], 'opsi_json' => $isi[$i][1]]), array_keys($isi));
}

it('acak soal: objektif selalu di depan, esai di belakang', function () {
    foreach (range(1, 20) as $benih) {
        $u = UrutanBeku::susun(soalAcak(), 0, true, true, new Randomizer(new Mt19937($benih)));
        expect(array_column($u, 'id'))->toHaveCount(6)->and(array_slice(array_column($u, 'id'), 4))->toEqualCanonicalizing([2, 5]);
    }
});

it('tanpa acak: urutan guru dan opsi tetap, kecuali kolom kanan menjodohkan', function () {
    $u = UrutanBeku::susun(soalAcak(), 0, false, false, new Randomizer(new Mt19937(3)));

    expect(array_column($u, 'id'))->toBe([1, 2, 3, 4, 5, 6])
        ->and($u[0]['o'])->toBe(['A', 'B', 'C', 'D'])
        ->and($u[3]['k'])->not->toBe(['a', 'b', 'c', 'd', 'e', 'f'])->toEqualCanonicalizing(['a', 'b', 'c', 'd', 'e', 'f'])
        ->and(UrutanBeku::susun(soalAcak(), 2, false, false))->toHaveCount(2);
});

it('menerjemahkan kode tampil dan kunci asli bolak-balik, membuang kode asing', function () {
    $pg = ['id' => 1, 'o' => ['C', 'A', 'D', 'B']];
    $jodoh = ['id' => 2, 'k' => ['c', 'a', 'b']];

    expect(UrutanBeku::keBrowser($pg, 'C'))->toBe('A')
        ->and(UrutanBeku::dariBrowser($pg, 'A'))->toBe('C')
        ->and(UrutanBeku::dariBrowser($pg, ['A', 'D', 'Z', ['x']]))->toBe(['C', 'B'])
        ->and(UrutanBeku::keBrowser($jodoh, ['1' => 'a']))->toBe([1 => 'B'])
        ->and(UrutanBeku::dariBrowser($jodoh, ['1' => 'B', '2' => 'Q']))->toBe([1 => 'a'])
        ->and(UrutanBeku::dariBrowser($pg, 'Z'))->toBeNull()
        ->and(UrutanBeku::dariBrowser(['id' => 3], ['1' => 'B']))->toBe([1 => 'B']);
});
