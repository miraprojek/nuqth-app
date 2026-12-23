<?php

use App\Support\Potensi\HitungPotensi;
use App\Support\Potensi\SusunNarasiEqSq;
use App\Support\Potensi\SusunNarasiTerpadu;

function masterLanjutan(): array
{
    return json_decode((string) file_get_contents(dirname(__DIR__, 3).'/database/data/potensi_lanjutan_master.json'), true);
}

/** Masukan mesin untuk satu instrumen master dengan jawaban per kode butir. */
function masukanLanjutan(string $kode, Closure $jawab): array
{
    $i = collect(masterLanjutan()['instrumen'])->firstWhere('kode', $kode);

    return [
        'metode' => $i['metode_skor'], 'skala' => $i['skala'], 'jenis' => $i['jenis_analisis'], 'dimensi' => $i['dimensi'], 'durasi' => null, 'min_detik' => null,
        'butir' => array_map(fn (array $b): array => ['id' => $b['kode_butir'], 'kode_dimensi' => $b['kode_dimensi'], 'arah' => $b['arah'], 'kunci' => $b['kunci'] ?? null], $i['butir']),
        'jawaban' => collect($i['butir'])->mapWithKeys(fn (array $b): array => [$b['kode_butir'] => $jawab($b)])->all(),
        'kategori' => collect($i['kategori'])->map(fn (int $b, string $l): array => ['dimensi_kode' => null, 'batas_atas' => $b, 'label' => $l])->values()->all(),
    ];
}

it('memuat butir sesuai kisi-kisi, dengan porsi negatif dan kode yang tidak menyebut dimensi', function () {
    foreach (['EQ' => [40, 8], 'EQ_WALI' => [10, 2], 'SQ' => [36, 6]] as $kode => [$jumlah, $per]) {
        $i = collect(masterLanjutan()['instrumen'])->firstWhere('kode', $kode);
        $dimensi = array_column($i['butir'], 'kode_dimensi');
        $negatif = count(array_filter($i['butir'], fn (array $b): bool => $b['arah'] === 'NEGATIF')) / $jumlah;

        expect($i['butir'])->toHaveCount($jumlah)->and(array_unique(array_count_values($dimensi)))->toBe([$dimensi[0] => $per])
            ->and($negatif)->toBeBetween(0.25, 0.3)
            ->and(array_unique(array_map(fn (array $b): int => preg_match('/^(EQ|EQW|SQ)-\d{3}$/', $b['kode_butir']), $i['butir'])))->toBe([1]);
    }

    $pnl = collect(masterLanjutan()['instrumen'])->firstWhere('kode', 'PENALARAN');
    expect($pnl['butir'])->toHaveCount(15)->and(collect($pnl['butir'])->every(fn (array $b): bool => in_array($b['kunci'], array_column($b['opsi'], 'id'), true) && count(array_unique(array_column($b['opsi'], 'teks'))) === 4))->toBeTrue();
});

it('membalik butir negatif: jawaban ideal bernilai 100, dan pola lurus terdeteksi', function () {
    $ideal = HitungPotensi::hitung(masukanLanjutan('EQ', fn (array $b): int => $b['arah'] === 'NEGATIF' ? 1 : 4));
    expect(array_unique($ideal['persen']))->toBe(['KD' => 100.0])->and($ideal['flag_kualitas'])->toBe([])->and($ideal['kategori']['KD'])->toBe('Sangat Baik');

    $lurus = HitungPotensi::hitung(masukanLanjutan('SQ', fn (): int => 4));
    expect($lurus['flag_kualitas'])->toContain('POLA_LURUS')->toContain('INKONSISTEN')->and($lurus['persen']['SY'])->toBe(66.67);
});

it('menyusun narasi EQ/SQ tanpa isian tersisa dan tanpa klaim berlebihan saat skor rendah', function () {
    $i = collect(masterLanjutan()['instrumen'])->firstWhere('kode', 'SQ');
    $dimensi = collect($i['dimensi'])->mapWithKeys(fn (array $d): array => [$d['kode'] => $d])->all();
    $teks = collect(masterLanjutan()['teks'])->where('jenis_analisis', 'SQ');
    $t = ['template' => $teks->where('kategori', 'template_narasi')->pluck('isi', 'kunci')->all(), 'flag' => $teks->where('kategori', 'flag')->pluck('isi', 'kunci')->all(), 'disclaimer' => $i['disclaimer']];
    $susun = fn (array $persen, array $flag = []): array => SusunNarasiEqSq::susun(['persen' => $persen, 'urutan' => array_keys($persen), 'flag_kualitas' => $flag, 'kategori_total' => 'Sedang Tumbuh'], $dimensi, $t, 'Muhammad Rizki')['paragraf'];

    $n = $susun(['MT' => 90, 'MQ' => 80, 'SB' => 70, 'SY' => 60, 'IH' => 50, 'NI' => 30], ['POLA_LURUS']);
    expect(implode(' ', $n))->not->toMatch('/[{}]/')->and($n['ringkasan'])->toContain('Makna & Tujuan Hidup dan Muraqabah')
        ->and($n['pengembangan'])->toContain('Nilai & Integritas')->and($n['penutup'])->toContain('Rizki')->and($n['kualitas'])->toContain('hampir semua jawaban');

    $rendah = $susun(['MT' => 30, 'MQ' => 25, 'SB' => 20, 'SY' => 20, 'IH' => 20, 'NI' => 10]);
    expect($rendah)->not->toHaveKey('kekuatan')->and(implode(' ', $rendah))->not->toContain('Perlu Dikembangkan');
    // Semua dimensi sama tinggi: tidak ada "area" yang dibuat-buat.
    expect($susun(array_fill_keys(['MT', 'MQ', 'SB', 'SY', 'IH', 'NI'], 80)))->not->toHaveKey('pengembangan');
});

it('menjalankan aturan silang hanya bila semua syaratnya terpenuhi', function () {
    $aturan = collect(masterLanjutan()['teks'])->where('kategori', 'aturan_silang')->mapWithKeys(fn (array $t): array => [$t['kunci'] => $t])->all();
    $kunci = fn (array $hasil): array => array_column(SusunNarasiTerpadu::silang($aturan, $hasil), 'kunci');
    $km = fn (string $d): array => ['persen' => [$d => 90], 'dominan' => [$d]];
    $eq = fn (array $p): array => ['persen' => $p, 'dominan' => []];

    expect(count($aturan))->toBeGreaterThanOrEqual(5)
        ->and($kunci(['KM' => $km('R'), 'EQ' => $eq(['KS' => 61])]))->toBe(['PEMIMPIN_KELOMPOK'])
        ->and($kunci(['KM' => $km('R'), 'EQ' => $eq(['KS' => 60])]))->toBe([])
        ->and($kunci(['KM' => $km('I'), 'EQ' => $eq(['PD' => 40])]))->toBe(['DAMPINGI_EMOSI'])
        ->and($kunci(['EQ' => $eq(['MD' => 80]), 'SQ' => $eq(['SB' => 80])]))->toBe(['MENTOR_SEBAYA'])
        ->and($kunci(['KM' => $km('R')]))->toBe([])
        ->and(SusunNarasiTerpadu::silang(['X' => ['judul' => 'x', 'isi' => 'x', 'data' => ['syarat' => [['sumber' => 'KM', 'dimensi' => 'R']]]]], ['KM' => $km('R')]))->toBe([]);
});
