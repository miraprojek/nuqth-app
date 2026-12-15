<?php

use App\Support\Pembinaan\Imt;
use App\Support\Pembinaan\Riasec;
use App\Support\Pembinaan\SurveiRasaAman;
use App\Support\Tahfidz\HitungTahfidz;
use App\Support\Tahfidz\Mushaf;
use Illuminate\Support\Carbon;

it('mushaf standar: 114 surah, 6.236 ayat, 30 juz tanpa celah', function () {
    expect(Mushaf::JUMLAH_AYAT)->toBe(6236)
        ->and(count(Mushaf::semuaSurah()))->toBe(114)
        ->and(Mushaf::jumlahAyat(1))->toBe(7)
        ->and(Mushaf::jumlahAyat(2))->toBe(286)
        ->and(Mushaf::jumlahAyat(114))->toBe(6)
        ->and(Mushaf::surah(1)['nama_arab'])->toBe('الفاتحة');

    $total = 0;
    $sebelum = 0;

    foreach (range(1, 30) as $juz) {
        [$awal, $akhir] = Mushaf::rentangJuz($juz);
        expect($awal)->toBe($sebelum + 1);
        $sebelum = $akhir;
        $total += Mushaf::ayatDalamJuz($juz);
    }

    expect($total)->toBe(6236)->and($sebelum)->toBe(6236);
});

it('mushaf: indeks ↔ posisi bolak-balik dan awal juz baku', function () {
    expect(Mushaf::indeks(1, 1))->toBe(1)
        ->and(Mushaf::indeks(2, 1))->toBe(8)
        ->and(Mushaf::posisi(6236))->toBe([114, 6])
        ->and(Mushaf::posisi(Mushaf::rentangJuz(30)[0]))->toBe([78, 1])
        ->and(Mushaf::posisi(Mushaf::rentangJuz(2)[0]))->toBe([2, 142])
        ->and(Mushaf::ada(1, 8))->toBeFalse()
        ->and(Mushaf::ada(115, 1))->toBeFalse();

    foreach ([1, 500, 3000, 6236] as $i) {
        [$s, $a] = Mushaf::posisi($i);
        expect(Mushaf::indeks($s, $a))->toBe($i);
    }

    expect(fn () => Mushaf::indeks(1, 8))->toThrow(InvalidArgumentException::class);
});

it('capaian tahfidz menggabungkan rentang tumpang tindih dan menghitung juz penuh', function () {
    [$a30, $b30] = Mushaf::rentangJuz(30);
    $c = HitungTahfidz::capaian([[$a30, $a30 + 99], [$a30 + 50, $b30], [1, 7], [8, 10]]);

    expect($c['juz_penuh'])->toBe(1)
        ->and($c['per_juz'][29])->toBe(Mushaf::ayatDalamJuz(30))
        ->and($c['per_juz'][0])->toBe(10)
        ->and($c['rentang'])->toBe([[1, 10], [$a30, $b30]])
        ->and($c['ayat_hafal'])->toBe(10 + Mushaf::ayatDalamJuz(30))
        ->and(HitungTahfidz::persenJuz(30, Mushaf::ayatDalamJuz(30) - 1))->toBe(99)
        ->and(HitungTahfidz::persenJuz(30, Mushaf::ayatDalamJuz(30)))->toBe(100)
        ->and(HitungTahfidz::persenTarget($c['per_juz'], [30, 29]))->toBe(round(Mushaf::ayatDalamJuz(30) * 100 / (Mushaf::ayatDalamJuz(30) + Mushaf::ayatDalamJuz(29)), 1));
});

it('predikat & persen seharusnya tahfidz', function () {
    expect(HitungTahfidz::predikat(92))->toBe('Mumtaz')
        ->and(HitungTahfidz::predikat(85))->toBe('Jayyid Jiddan')
        ->and(HitungTahfidz::predikat(70))->toBe('Jayyid')
        ->and(HitungTahfidz::predikat(59.9))->toBe('Rasib')
        ->and(HitungTahfidz::rata(80, 75))->toBe(77.5)
        ->and(HitungTahfidz::persenSeharusnya(Carbon::parse('2026-01-01'), Carbon::parse('2026-01-11'), Carbon::parse('2026-01-06')))->toBe(50.0)
        ->and(HitungTahfidz::persenSeharusnya(Carbon::parse('2026-01-01'), Carbon::parse('2026-01-11'), Carbon::parse('2027-01-01')))->toBe(100.0);
});

it('IMT & kategorinya', function () {
    expect(Imt::hitung(150, 45))->toBe(20.0)
        ->and(Imt::kategori(20.0))->toBe('normal')
        ->and(Imt::kategori(16.9))->toBe('sangat_kurus')
        ->and(Imt::kategori(26.0))->toBe('gemuk')
        ->and(Imt::lampu('obesitas'))->toBe('danger')
        ->and(Imt::hitung(null, 45))->toBeNull()
        ->and(Imt::label(null))->toBe('—');
});

it('RIASEC: skor per tipe, kode 3 huruf deterministik, rekomendasi dari 2 tipe teratas', function () {
    $jawaban = array_map(fn (array $b): int => $b[0] === 'S' ? 2 : ($b[0] === 'A' ? 1 : 0), Riasec::BUTIR);
    $h = Riasec::hitung($jawaban);

    expect($h['skor']['S'])->toBeGreaterThan($h['skor']['A'])
        ->and($h['skor']['R'])->toBe(0)
        ->and($h['kode'])->toBe('SAR')
        ->and($h['rekomendasi']['jurusan'])->toContain(...Riasec::REKOMENDASI['S']['jurusan']);
});

it('survei rasa aman: skor 0–100 dan penanda merasa tidak aman', function () {
    $semua = fn (int $v): array => array_fill_keys(array_keys(SurveiRasaAman::BUTIR), $v);

    expect(SurveiRasaAman::nilai($semua(4)))->toBe(['skor' => 100, 'merasa_tidak_aman' => false])
        ->and(SurveiRasaAman::nilai($semua(1)))->toBe(['skor' => 0, 'merasa_tidak_aman' => true])
        ->and(SurveiRasaAman::nilai([...$semua(4), 'fisik' => 1])['merasa_tidak_aman'])->toBeTrue()
        ->and(SurveiRasaAman::lampu(80))->toBe('ok')
        ->and(SurveiRasaAman::lampu(60))->toBe('warn')
        ->and(SurveiRasaAman::lampu(40))->toBe('danger');
});
