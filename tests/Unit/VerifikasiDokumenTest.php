<?php

use App\Enums\JenisDokumenVerifikasi;
use App\Support\Verifikasi\VerifikasiDokumenService;

it('membuat kode berformat prefiks.tahun-sem.acak.hmac yang lolos normalisasi', function (JenisDokumenVerifikasi $jenis, string $prefiks) {
    $svc = new VerifikasiDokumenService;
    $kode = $svc->buatKode($jenis, '2026-1');

    expect($kode)->toMatch('/^'.$prefiks.'\.2026-1\.[0-9a-f]{12}\.[0-9a-f]{6}$/')
        ->and($svc->normalkan($kode))->toBe($kode)
        ->and($svc->normalkan(strtolower($kode)))->toBe($kode);
})->with([
    [JenisDokumenVerifikasi::RaporPondok, 'R'],
    [JenisDokumenVerifikasi::RaporFormal, 'R'],
    [JenisDokumenVerifikasi::Asts, 'ASTS'],
    [JenisDokumenVerifikasi::Khs, 'KHS'],
    [JenisDokumenVerifikasi::Analitik, 'ANL'],
    [JenisDokumenVerifikasi::Profil, 'PRF'],
    [JenisDokumenVerifikasi::Transkrip, 'T'],
    [JenisDokumenVerifikasi::Ijazah, 'IJZ'],
]);

it('menolak kode karangan, segel palsu, dan bentuk asing', function () {
    $svc = new VerifikasiDokumenService;
    $kode = $svc->buatKode(JenisDokumenVerifikasi::Khs, '2026-2');
    $palsu = substr($kode, 0, -1).(str_ends_with($kode, '0') ? '1' : '0');

    expect($svc->normalkan($palsu))->toBeNull()
        ->and($svc->normalkan('KHS.2026-2.aaaaaaaaaaaa.bbbbbb'))->toBeNull()
        ->and($svc->normalkan('R.2026-3.aaaaaaaaaaaa.bbbbbb'))->toBeNull()
        ->and($svc->normalkan("R.2026-1.aaaaaaaaaaaa.bbbbbb' OR 1=1"))->toBeNull()
        ->and($svc->normalkan(''))->toBeNull();
});

it('sidik payload kanonik tidak terpengaruh urutan kunci tetapi berubah bila isi berubah', function () {
    $svc = new VerifikasiDokumenService;
    $a = $svc->sidik(['nilai' => ['b' => 80, 'a' => 70.5], 'santri' => 1]);
    $b = $svc->sidik(['santri' => 1, 'nilai' => ['a' => 70.5, 'b' => 80]]);

    expect($a)->toBe($b)->toHaveLength(64)
        ->and($svc->sidik(['santri' => 1, 'nilai' => ['a' => 70.5, 'b' => 81]]))->not->toBe($a);
});

it('metadata publik hanya menerima kunci daftar putih', function () {
    $svc = new VerifikasiDokumenService;

    expect($svc->saringMetadata(['lembaga' => 'TMI', 'pemilik' => 'Ahmad F.', 'kelas' => null]))
        ->toBe(['lembaga' => 'TMI', 'pemilik' => 'Ahmad F.']);

    foreach (['nilai', 'nik', 'alamat', 'no_hp', 'tunggakan'] as $terlarang) {
        expect(fn () => $svc->saringMetadata([$terlarang => 'x']))->toThrow(InvalidArgumentException::class);
    }
});

it('menyamarkan nama pemilik', function () {
    expect(VerifikasiDokumenService::samarkanNama('Ahmad Fauzi ramadhan'))->toBe('Ahmad F. R.')
        ->and(VerifikasiDokumenService::samarkanNama('Aisyah'))->toBe('Aisyah')
        ->and(VerifikasiDokumenService::samarkanNama('  '))->toBe('');
});
