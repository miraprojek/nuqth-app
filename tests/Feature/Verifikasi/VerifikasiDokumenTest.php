<?php

use App\Actions\Verifikasi\CabutVerifikasiDokumen;
use App\Actions\Verifikasi\TerbitkanVerifikasiDokumen;
use App\Agent\Risk;
use App\Enums\JenisDokumenVerifikasi;
use App\Enums\StatusDokumenVerifikasi;
use App\Models\AuditLog;
use App\Models\DokumenVerifikasi;
use App\Support\Verifikasi\VerifikasiDokumenService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

function terbitUji(array $ubah = []): array
{
    $unit = $ubah['unit'] ?? unit();
    unset($ubah['unit']);

    return jalankan(TerbitkanVerifikasiDokumen::class, $ubah['oleh'] ?? admin(), array_merge([
        'jenis' => JenisDokumenVerifikasi::RaporPondok->value,
        'jalur' => 'pondok_tmi',
        'unit_id' => $unit->id,
        'subjek_type' => 'santri',
        'subjek_id' => 77,
        'periode_label' => '2026/2027 Ganjil',
        'tahun_semester' => '2026-1',
        'final' => true,
        'payload' => ['nilai' => ['fiqih' => 88, 'nahwu' => 71.5], 'nik' => '3201010101010001', 'alamat' => 'Jl. Rahasia 9', 'hp' => '081234567890', 'tunggakan' => 1500000],
        'metadata' => ['lembaga' => 'TMI Uji', 'pemilik' => 'Ahmad F. R.', 'kelas' => '3B'],
    ], array_diff_key($ubah, ['oleh' => 1])))->data;
}

it('menerbitkan kode idempoten dan mengganti versi saat isi berubah', function () {
    $unit = unit();
    $a = terbitUji(['unit' => $unit]);
    $b = terbitUji(['unit' => $unit]);

    expect($a['kode'])->toBe($b['kode'])->and($b['baru'])->toBeFalse()
        ->and(DokumenVerifikasi::query()->count())->toBe(1);

    $c = terbitUji(['unit' => $unit, 'payload' => ['nilai' => ['fiqih' => 90]]]);

    expect($c['kode'])->not->toBe($a['kode'])
        ->and(DokumenVerifikasi::query()->where('kode', $a['kode'])->sole()->status)->toBe(StatusDokumenVerifikasi::Diganti);

    $this->get('/verifikasi/dokumen/'.$a['kode'])->assertOk()->assertSee('DIGANTI VERSI BARU')->assertSee($c['kode'], false);
    $this->get('/verifikasi/dokumen/'.$c['kode'])->assertOk()->assertSee('SAH &amp; TERDAFTAR', false);
});

it('halaman publik sah tanpa membocorkan nilai, NIK, alamat, HP, atau tunggakan', function () {
    $hasil = terbitUji();

    $res = $this->get('/verifikasi/dokumen/'.$hasil['kode']);

    $res->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('SAH &amp; TERDAFTAR', false)
        ->assertSee('Rapor Pondok TMI')
        ->assertSee('Ahmad F. R.')
        ->assertSee('2026/2027 Ganjil')
        ->assertSee('Final');

    expect($res->headers->get('Cache-Control'))->toContain('no-store');

    foreach (['3201010101010001', 'Jl. Rahasia', '081234567890', '1500000', '1.500.000', '71.5', '71,5'] as $rahasia) {
        $res->assertDontSee($rahasia);
    }
});

it('kode palsu, tak terdaftar, dan baris yang diubah langsung di DB tampil tidak ditemukan', function () {
    $hasil = terbitUji();
    $svc = app(VerifikasiDokumenService::class);

    $this->get('/verifikasi/dokumen/R.2026-1.aaaaaaaaaaaa.bbbbbb')->assertNotFound()->assertSee('TIDAK DITEMUKAN');
    $this->get('/verifikasi/dokumen/'.$svc->buatKode(JenisDokumenVerifikasi::Khs, '2026-1'))->assertNotFound();

    DB::table('dokumen_verifikasi')->where('kode', $hasil['kode'])->update(['payload_hash' => str_repeat('0', 64)]);
    $this->get('/verifikasi/dokumen/'.$hasil['kode'])->assertNotFound();
});

it('mencabut kode R2 dengan alasan wajib dan tercatat di audit', function () {
    $hasil = terbitUji();
    $dok = DokumenVerifikasi::query()->where('kode', $hasil['kode'])->sole();

    expect(fn () => jalankan(CabutVerifikasiDokumen::class, admin(), ['dokumen_verifikasi_id' => $dok->id, 'alasan' => 'salah']))
        ->toThrow(ValidationException::class);

    jalankan(CabutVerifikasiDokumen::class, admin(), ['dokumen_verifikasi_id' => $dok->id, 'alasan' => 'Salah cetak nama wali kelas']);

    expect($dok->refresh()->status)->toBe(StatusDokumenVerifikasi::Dicabut)
        ->and(AuditLog::query()->where('action', app(CabutVerifikasiDokumen::class)->key())->sole()->risk)->toBe(Risk::R2);

    $this->get('/verifikasi/dokumen/'.$dok->kode)->assertOk()->assertSee('DICABUT')->assertDontSee('Salah cetak');

    expect(fn () => jalankan(CabutVerifikasiDokumen::class, admin(), ['dokumen_verifikasi_id' => $dok->id, 'alasan' => 'Dicabut dua kali tidak boleh']))
        ->toThrow(ValidationException::class);
});

it('wali kelas tidak boleh mencabut dan unit lain tidak boleh diterbitkan', function () {
    $tmi = unit();
    $smp = unit('SMP', 'smp');
    $hasil = terbitUji(['unit' => $tmi]);
    $dok = DokumenVerifikasi::query()->where('kode', $hasil['kode'])->sole();

    $wali = pengguna('wali_kelas', [$tmi]);
    expect(fn () => jalankan(CabutVerifikasiDokumen::class, $wali, ['dokumen_verifikasi_id' => $dok->id, 'alasan' => 'Mencoba mencabut tanpa izin']))
        ->toThrow(AuthorizationException::class);

    $adminTmi = pengguna('admin_unit', [$tmi]);
    expect(fn () => jalankan(TerbitkanVerifikasiDokumen::class, $adminTmi, [
        'jenis' => 'khs', 'unit_id' => $smp->id, 'subjek_type' => 'santri', 'subjek_id' => 1,
        'periode_label' => '2026/2027 Ganjil', 'tahun_semester' => '2026-1', 'payload' => ['a' => 1],
    ]))->toThrow(AuthorizationException::class);
});

it('throttle halaman verifikasi publik 30 per menit', function () {
    for ($i = 0; $i < 30; $i++) {
        $this->get('/verifikasi/dokumen/R.2026-1.aaaaaaaaaaaa.bbbbbb');
    }

    $this->get('/verifikasi/dokumen/R.2026-1.aaaaaaaaaaaa.bbbbbb')->assertStatus(429);
});

it('komponen QR PDF memuat QR data URI, kode, dan panduan tiga bahasa', function (string $bahasa, string $teks) {
    $hasil = terbitUji();
    $fontArab = ['regular' => resource_path('fonts/Amiri-Arabic-Regular.ttf'), 'bold' => resource_path('fonts/Amiri-Arabic-Bold.ttf')];

    $html = Blade::render('@include("dokumen._gaya-akademik")<x-pdf.qr-verifikasi :kode="$kode" :bahasa="$bahasa" />', ['kode' => $hasil['kode'], 'bahasa' => $bahasa, 'fontArab' => $fontArab]);

    expect($html)->toContain('data:image/svg+xml;base64,')->toContain($hasil['kode'])->toContain($teks);

    $pdf = Pdf::loadHTML('<html><body>'.$html.'</body></html>')->output();
    expect(substr($pdf, 0, 4))->toBe('%PDF');
})->with([
    ['id', 'Pindai QR'],
    ['en', 'Scan the QR code'],
    ['ar', 'lang="ar"'],
]);
