<?php

use App\Enums\JenisSoal;
use App\Enums\ModeSkor;
use App\Models\Soal;
use App\Support\Cbt\ButirSoal;
use App\Support\Cbt\KataKunci;
use App\Support\Cbt\SkorCbt;
use App\Support\Ekspor\SelAman;
use Illuminate\Validation\ValidationException;

it('menghitung skor sesuai §8 untuk tiap tipe, parsial dan mutlak', function (JenisSoal $jenis, mixed $kunci, mixed $jawaban, float $bobot, float $parsial, float $mutlak) {
    expect(SkorCbt::skor($jenis, $kunci, $jawaban, ModeSkor::Parsial, $bobot))->toBe($parsial)
        ->and(SkorCbt::skor($jenis, $kunci, $jawaban, ModeSkor::Mutlak, $bobot))->toBe($mutlak);
})->with([
    'PG benar' => [JenisSoal::Pg, 'C', 'C', 2, 2.0, 2.0],
    'PG salah' => [JenisSoal::Pg, 'C', 'A', 2, 0.0, 0.0],
    'PG kosong' => [JenisSoal::Pg, 'C', null, 2, 0.0, 0.0],
    'PGK semua benar' => [JenisSoal::PgKompleks, ['A', 'D'], ['A', 'D'], 2, 2.0, 2.0],
    'PGK sebagian' => [JenisSoal::PgKompleks, ['A', 'D'], ['A'], 2, 1.0, 0.0],
    'PGK 2 benar 1 salah dari 3' => [JenisSoal::PgKompleks, ['A', 'B', 'C'], ['A', 'B', 'D'], 3, 1.0, 0.0],
    'PGK tidak pernah minus' => [JenisSoal::PgKompleks, ['A'], ['B', 'C'], 2, 0.0, 0.0],
    'BS 2 dari 3' => [JenisSoal::Bs, ['1' => 'B', '2' => 'S', '3' => 'B'], ['1' => 'B', '2' => 'S', '3' => 'S'], 1, 0.67, 0.0],
    'BS penuh' => [JenisSoal::Bs, ['1' => 'B', '2' => 'S'], ['1' => 'B', '2' => 'S'], 1, 1.0, 1.0],
    'JODOH 1 dari 4' => [JenisSoal::Menjodohkan, ['1' => 'c', '2' => 'a', '3' => 'b', '4' => 'd'], ['1' => 'c', '2' => 'b'], 4, 1.0, 0.0],
]);

it('esai menunggu guru dan jawaban dari browser dibersihkan menurut opsi soal', function () {
    expect(SkorCbt::skor(JenisSoal::Esai, null, 'apa pun', ModeSkor::Parsial, 5))->toBeNull();

    $pg = new Soal(['jenis' => JenisSoal::Pg, 'opsi_json' => [['k' => 'A', 't' => 'x'], ['k' => 'B', 't' => 'y']]]);
    $jodoh = new Soal(['jenis' => JenisSoal::Menjodohkan, 'opsi_json' => ['kiri' => [['k' => '1', 't' => 'x']], 'kanan' => [['k' => 'a', 't' => 'y']]]]);
    $esai = new Soal(['jenis' => JenisSoal::Esai]);

    expect(SkorCbt::bersih($pg, 'Z'))->toBeNull()
        ->and(SkorCbt::bersih($pg, ['B']))->toBeNull()
        ->and(SkorCbt::bersih($pg, 'B'))->toBe('B')
        ->and(SkorCbt::bersih($jodoh, ['1' => 'a', '9' => 'a']))->toBe([1 => 'a'])
        ->and(mb_strlen(SkorCbt::bersih($esai, str_repeat('ب', 6000))))->toBe(5000);
});

it('kata kunci Arab cocok tanpa peduli harakat, tatweel, dan variasi huruf', function () {
    $kunci = KataKunci::urai("الصَّلَاة|صلاة=2; إيمان\nmusa");
    expect($kunci)->toBe([['k' => ['الصَّلَاة', 'صلاة'], 'b' => 2.0], ['k' => ['إيمان'], 'b' => 1.0], ['k' => ['musa'], 'b' => 1.0]]);

    $saran = KataKunci::saran('الصـــلاه عماد الدين، والايمان... ايمان!', $kunci, 4);
    expect($saran['skor'])->toBe(3.0)->and($saran['alasan'])->toContain('Belum ada: musa')
        ->and(KataKunci::saran('Musang dan amusa', KataKunci::urai('musa'), 5)['skor'])->toBe(0.0)
        ->and(KataKunci::saran('apa pun', [], 5))->toBeNull()
        ->and(KataKunci::normal('مُوسَىٰ'))->toBe('موسي')
        ->and(KataKunci::urai(KataKunci::tulis($kunci)))->toBe($kunci);
});

it('kunci opsi disusun ulang dan batas tiap tipe ditegakkan', function () {
    $o = fn (int $n, string $awal = 'x'): array => array_map(fn (int $i): array => ['k' => "{$awal}{$i}", 't' => "<p>{$awal}{$i}</p>"], range(1, $n));

    expect(ButirSoal::baku(JenisSoal::Pg, $o(3), 'x3')['kunci'])->toBe('C')
        ->and(ButirSoal::baku(JenisSoal::PgKompleks, $o(4), ['x4', 'x1'])['kunci'])->toBe(['A', 'D'])
        ->and(ButirSoal::baku(JenisSoal::Bs, $o(2), ['x1' => 'S', 'x2' => 'B'])['kunci'])->toBe([1 => 'S', 2 => 'B'])
        ->and(ButirSoal::baku(JenisSoal::Menjodohkan, ['kiri' => $o(2, 'l'), 'kanan' => $o(3, 'r')], ['l1' => 'r3', 'l2' => 'r1'])['kunci'])->toBe([1 => 'c', 2 => 'a']);

    foreach ([
        [JenisSoal::Pg, $o(1), 'x1'], [JenisSoal::Pg, $o(7), 'x1'], [JenisSoal::Pg, $o(3), ['x1', 'x2']], [JenisSoal::Pg, $o(3), null],
        [JenisSoal::PgKompleks, $o(3), []], [JenisSoal::Bs, $o(21), []], [JenisSoal::Bs, $o(2), ['x1' => 'B']],
        [JenisSoal::Menjodohkan, ['kiri' => $o(3, 'l'), 'kanan' => $o(2, 'r')], []], [JenisSoal::Menjodohkan, ['kiri' => $o(2, 'l'), 'kanan' => $o(13, 'r')], []],
        [JenisSoal::Isian, null, null],
    ] as [$jenis, $opsi, $kunci]) {
        expect(fn () => ButirSoal::baku($jenis, $opsi, $kunci))->toThrow(ValidationException::class);
    }
});

it('teks berawalan rumus diamankan untuk ekspor', function () {
    expect(SelAman::baris(['=1+1', '+62', '-5', '@a', "\tx", 'aman', 90.5, null]))->toBe(["'=1+1", "'+62", "'-5", "'@a", "'\tx", 'aman', 90.5, null]);
});
