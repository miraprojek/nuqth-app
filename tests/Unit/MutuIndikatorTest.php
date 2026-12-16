<?php

use App\Enums\KategoriMutu;
use App\Kinerja\RaporKinerjaUstadz;
use App\Kinerja\SkorKinerja;
use App\Mutu\HasilIndikator;
use App\Mutu\Indikator\HasilBelajar;
use App\Mutu\Indikator\Indicator;
use App\Mutu\Indikator\KarakterKebiasaan;
use App\Mutu\Indikator\Kebinekaan;
use App\Mutu\Indikator\KehadiranSantri;
use App\Mutu\Indikator\Keuangan;
use App\Mutu\Indikator\KualitasPembelajaran;
use App\Mutu\Indikator\PenyerapanLulusan;
use App\Mutu\Indikator\RasaAman;
use App\Mutu\RaporPondok;
use Carbon\CarbonImmutable;

/*
| Rumus 8 indikator Rapor Pondok (SPEC §8.2) diuji murni lewat nilai(): di bawah syarat minimum, lalu batas
| kategori 59/60 (Perlu perbaikan → Perlu penguatan) dan 79/80 (Perlu penguatan → Baik).
*/

/**
 * Per indikator: [kelas, fn(skor target) => data mentah yang tepat menghasilkan skor itu, data di bawah syarat minimum].
 *
 * @return array<string, array{class-string<Indicator>, Closure(int): array<string, int|float>, array<string, int|float>}>
 */
function petaIndikator(): array
{
    return [
        'hasil belajar' => [HasilBelajar::class,
            fn (int $s): array => ['mapel_kelas' => 10, 'mapel_kelas_dinilai' => 10, 'pasangan' => 100, 'tuntas' => $s],
            ['mapel_kelas' => 10, 'mapel_kelas_dinilai' => 2, 'pasangan' => 40, 'tuntas' => 40]],
        'kehadiran santri' => [KehadiranSantri::class,
            fn (int $s): array => ['catatan' => 100, 'hadir' => $s, 'hari' => KehadiranSantri::MIN_HARI],
            ['catatan' => 50, 'hadir' => 50, 'hari' => KehadiranSantri::MIN_HARI - 1]],
        'karakter & kebiasaan' => [KarakterKebiasaan::class,
            fn (int $s): array => ['hari' => KarakterKebiasaan::MIN_HARI, 'entri' => 70, 'santri_aktif' => 100, 'poin' => 0, 'rata_kebiasaan' => $s * 7 / 100],
            ['hari' => KarakterKebiasaan::MIN_HARI - 1, 'entri' => 60, 'santri_aktif' => 100, 'poin' => 0, 'rata_kebiasaan' => 7]],
        'rasa aman' => [RasaAman::class,
            fn (int $s): array => ['responden_aman' => RasaAman::MIN_RESPONDEN, 'rata_aman' => $s, 'responden_mutu' => 0, 'rata_mutu' => 0, 'laporan_terbuka' => 0],
            ['responden_aman' => RasaAman::MIN_RESPONDEN - 1, 'rata_aman' => 100, 'responden_mutu' => 0, 'rata_mutu' => 0, 'laporan_terbuka' => 0]],
        'kualitas pembelajaran' => [KualitasPembelajaran::class,
            fn (int $s): array => ['responden' => 0, 'rata_survei' => 0, 'supervisi' => 1, 'rata_supervisi' => $s, 'sesi_terjadwal' => 0, 'sesi_berjurnal' => 0],
            ['responden' => KualitasPembelajaran::MIN_RESPONDEN - 1, 'rata_survei' => 5, 'supervisi' => 0, 'rata_supervisi' => 0, 'sesi_terjadwal' => 10, 'sesi_berjurnal' => 10]],
        'kebinekaan' => [Kebinekaan::class,
            fn (int $s): array => ['responden' => Kebinekaan::MIN_RESPONDEN, 'rata' => 1 + $s / 25],
            ['responden' => Kebinekaan::MIN_RESPONDEN - 1, 'rata' => 5]],
        'keuangan' => [Keuangan::class,
            fn (int $s): array => ['tagihan' => Keuangan::MIN_TAGIHAN, 'bersih' => 100_000, 'terbayar' => $s * 1_000],
            ['tagihan' => Keuangan::MIN_TAGIHAN - 1, 'bersih' => 100_000, 'terbayar' => 100_000]],
        'penyerapan lulusan' => [PenyerapanLulusan::class,
            fn (int $s): array => ['responden' => 100, 'terserap' => $s],
            ['responden' => PenyerapanLulusan::MIN_RESPONDEN - 1, 'terserap' => 9]],
    ];
}

dataset('indikator', fn () => array_map(fn (array $p): array => [$p], petaIndikator()));

it('tidak memberi skor & kategori bila data di bawah syarat minimum', function (array $p) {
    [$kelas, , $kurang] = $p;
    $h = app($kelas)->nilai($kurang);

    expect($h->cukup)->toBeFalse()
        ->and($h->skor)->toBeNull()
        ->and($h->kategori())->toBeNull()
        ->and($h->kekurangan)->not->toBe('');
})->with('indikator');

it('menggolongkan skor tepat di batas 59, 60, 79, dan 80', function (array $p) {
    [$kelas, $data] = $p;
    $harap = [59 => KategoriMutu::Perbaikan, 60 => KategoriMutu::Penguatan, 79 => KategoriMutu::Penguatan, 80 => KategoriMutu::Baik];

    foreach ($harap as $skor => $kategori) {
        $h = app($kelas)->nilai($data($skor));
        expect($h->cukup)->toBeTrue()
            ->and($h->skor)->toBe($skor)
            ->and($h->kategori())->toBe($kategori);
    }
})->with('indikator');

it('membulatkan sebelum menggolongkan: 79,6 menjadi 80 dan Baik', function () {
    $h = app(KehadiranSantri::class)->nilai(['catatan' => 1000, 'hadir' => 796, 'hari' => 5]);

    expect($h->skor)->toBe(80)->and($h->kategori())->toBe(KategoriMutu::Baik);
});

it('mengurangi skor rasa aman 5 poin per laporan perundungan terbuka, maksimal 30', function () {
    $dasar = ['responden_aman' => 20, 'rata_aman' => 90, 'responden_mutu' => 0, 'rata_mutu' => 0];

    expect(app(RasaAman::class)->nilai([...$dasar, 'laporan_terbuka' => 2])->skor)->toBe(80)
        ->and(app(RasaAman::class)->nilai([...$dasar, 'laporan_terbuka' => 50])->skor)->toBe(60);
});

it('menormalkan bobot kualitas pembelajaran bila komponen survei tidak ada', function () {
    $h = app(KualitasPembelajaran::class)->nilai(['responden' => 0, 'rata_survei' => 0, 'supervisi' => 2, 'rata_supervisi' => 90, 'sesi_terjadwal' => 10, 'sesi_berjurnal' => 6]);

    // (90×40 + 60×20) / 60 = 80
    expect($h->skor)->toBe(80);
});

it('hanya menampilkan skor total bila minimal 3 bidang memenuhi syarat', function () {
    $pada = CarbonImmutable::parse('2026-12-14');
    $cukup = fn (string $k, int $s): HasilIndikator => new HasilIndikator($k, $k, $s, true, '');
    $kurang = fn (string $k): HasilIndikator => new HasilIndikator($k, $k, null, false, '', 'kurang');

    $dua = RaporPondok::rangkum([$cukup('a', 90), $cukup('b', 70), $kurang('c'), $kurang('d')], $pada);
    expect($dua->skor)->toBeNull()->and($dua->bidangCukup)->toBe(2)->and($dua->kategori())->toBeNull();

    $tiga = RaporPondok::rangkum([$cukup('a', 90), $cukup('b', 70), $cukup('c', 79), $kurang('d')], $pada);
    expect($tiga->skor)->toBe(80)->and($tiga->bidangCukup)->toBe(3)->and($tiga->kategori())->toBe(KategoriMutu::Baik)
        ->and($tiga->kurangData())->toHaveCount(1);
});

it('menghitung skor supervisi berbobot, rata kompetensi PKG, dan predikat', function () {
    $butir = [['kode' => 'A', 'bobot' => 2], ['kode' => 'B', 'bobot' => 1], ['kode' => 'C', 'bobot' => 1]];

    expect(SkorKinerja::berbobot($butir, ['A' => 4, 'B' => 3, 'C' => 2]))->toBe(81.25)
        ->and(SkorKinerja::berbobot($butir, []))->toBe(0.0)
        ->and(SkorKinerja::rataKompetensi(['x' => 4, 'y' => 2]))->toBe(75.0)
        ->and(SkorKinerja::predikat(91))->toBe('Amat Baik')
        ->and(SkorKinerja::predikat(90.99))->toBe('Baik')
        ->and(SkorKinerja::predikat(76))->toBe('Baik')
        ->and(SkorKinerja::predikat(61))->toBe('Cukup')
        ->and(SkorKinerja::predikat(51))->toBe('Sedang')
        ->and(SkorKinerja::predikat(50.9))->toBe('Kurang');
});

it('menggabungkan komponen kinerja ustadz dan menormalkan bobot komponen kosong', function () {
    expect(RaporKinerjaUstadz::gabung([]))->toBeNull()
        ->and(RaporKinerjaUstadz::gabung(['kehadiran' => 100, 'jurnal' => 50, 'nilai' => 100, 'supervisi' => 50]))->toBe(75)
        ->and(RaporKinerjaUstadz::gabung(['kehadiran' => 90, 'jurnal' => 70, 'nilai' => null, 'supervisi' => null]))->toBe(80)
        ->and(RaporKinerjaUstadz::gabung(['kehadiran' => 150]))->toBe(100);
});
