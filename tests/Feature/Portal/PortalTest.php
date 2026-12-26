<?php

use App\Actions\Keuangan\VerifikasiBuktiTransfer;
use App\Actions\Portal\AjukanIzinPulangWali;
use App\Actions\Portal\KonfirmasiTransferWali;
use App\Enums\StatusIzinSantri;
use App\Http\Middleware\AksesPortal;
use App\Models\Alumni;
use App\Models\AuditLog;
use App\Models\BuktiTransfer;
use App\Models\IzinSantri;
use App\Models\Santri;
use App\Models\TabunganRekening;
use App\Models\Unit;
use App\Models\User;
use App\Models\Wali;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/**
 * Portal Santri & Wali (SPEC §11, Fase 10 M4; D-118): login email/HP, isolasi data antar-keluarga,
 * pemilih anak, izin pulang, konfirmasi transfer (tagihan/tabungan), tanpa kebocoran NIK/sandi.
 */
function keluargaUji(int $jumlahAnak = 2, string $hp = '6281234500001'): array
{
    $unit = Unit::query()->withoutGlobalScopes()->where('kode', 'TMI')->first() ?? unit();
    $kelas = kelasUji($unit, null, '7A-'.$hp);
    $user = pengguna('wali_santri', [], ['email' => "wali{$hp}@contoh.test", 'phone' => $hp, 'password' => 'Sandi-Rahasia-123']);
    $wali = Wali::query()->create(['nama' => 'Bapak '.$hp, 'hubungan' => 'ayah', 'user_id' => $user->id, 'phone' => $hp]);
    $anak = collect(range(1, $jumlahAnak))->map(function (int $i) use ($unit, $kelas, $wali): Santri {
        $s = santriUji($unit, $kelas, ['nama' => "Anak {$i} {$wali->id}"]);
        $s->wali()->attach($wali->id, ['hubungan' => 'ayah', 'is_utama' => true]);

        return $s;
    });

    return ['unit' => $unit, 'kelas' => $kelas, 'user' => $user, 'wali' => $wali, 'anak' => $anak];
}

it('tamu diarahkan ke halaman masuk; masuk dengan email atau nomor HP; staf ditolak dengan pesan seragam', function () {
    $k = keluargaUji(1);

    $this->get('/portal')->assertRedirect(route('filament.admin.auth.login'));
    $this->get(route('portal.masuk'))->assertRedirect(route('filament.admin.auth.login'));

    $this->post(route('portal.masuk.kirim'), ['identitas' => '0812-3450-0001', 'password' => 'Sandi-Rahasia-123'])->assertRedirect(route('portal'));
    $this->assertAuthenticatedAs($k['user']);
    $this->post(route('portal.keluar'))->assertRedirect(route('filament.admin.auth.login'));
    $this->assertGuest();

    // Tujuan /admin yang tersisa di sesi diabaikan; tujuan di dalam portal dihormati.
    $this->withSession(['url.intended' => url('/admin/keuangan/bukti-transfer')])
        ->post(route('portal.masuk.kirim'), ['identitas' => $k['user']->email, 'password' => 'Sandi-Rahasia-123'])->assertRedirect(route('portal'));
    auth()->logout();
    $this->withSession(['url.intended' => route('portal.tagihan')])
        ->post(route('portal.masuk.kirim'), ['identitas' => $k['user']->email, 'password' => 'Sandi-Rahasia-123'])->assertRedirect(route('portal.tagihan'));
    auth()->logout();

    $staf = pengguna('bendahara', [], ['email' => 'staf@contoh.test', 'password' => 'Sandi-Rahasia-123']);
    $this->post(route('portal.masuk.kirim'), ['identitas' => 'staf@contoh.test', 'password' => 'Sandi-Rahasia-123'])
        ->assertSessionHasErrors(['identitas' => 'Identitas atau kata sandi tidak cocok.']);
    $this->post(route('portal.masuk.kirim'), ['identitas' => $k['user']->email, 'password' => 'salah'])
        ->assertSessionHasErrors(['identitas' => 'Identitas atau kata sandi tidak cocok.']);
    $this->assertGuest();
    expect($staf->can('portal.akses'))->toBeFalse();
});

it('wali hanya melihat anaknya: pemilih anak, ?anak= anak orang lain 403, dan halaman tidak membocorkan NIK', function () {
    $a = keluargaUji(2, '6281234500001');
    $b = keluargaUji(1, '6281234500002');
    $a['anak'][0]->forceFill(['nik' => '3201010101010001'])->save();

    $this->actingAs($a['user']);
    $this->get('/portal')->assertOk()
        ->assertSee($a['anak'][0]->nama)->assertSee('nq-p-anak', false)->assertSee('nq-portal-nav', false)
        ->assertSee('Hafalan &amp; Nilai', false)->assertDontSee('3201010101010001');

    $this->get('/portal?anak='.$a['anak'][1]->id)->assertOk()->assertSee($a['anak'][1]->nama);
    $this->get('/portal/tagihan')->assertOk()->assertSee($a['anak'][1]->nama);
    $this->get('/portal?anak='.$b['anak'][0]->id)->assertForbidden();

    foreach (['/portal/kehadiran', '/portal/hafalan', '/portal/nilai', '/portal/tagihan', '/portal/pesan', '/portal/profil'] as $url) {
        $this->get($url)->assertOk()->assertDontSee($b['anak'][0]->nama)->assertDontSee('3201010101010001');
    }

    // Wali satu anak: tanpa pemilih.
    $this->actingAs($b['user'])->get('/portal')->assertOk()->assertDontSee('nq-p-anak', false);
});

it('santri melihat navigasi santri dengan AI Tutor di tengah bertinta Kuningan', function () {
    $k = keluargaUji(1, '6281234500003');
    $akun = pengguna('santri', [], ['email' => 'santri@contoh.test']);
    $k['anak'][0]->forceFill(['user_id' => $akun->id])->save();

    $html = $this->actingAs($akun)->get('/portal')->assertOk()->assertSee('AI Tutor')->assertDontSee('nq-p-anak', false)->getContent();
    preg_match_all('/<a href="[^"]*"[^>]*>\s*<svg/', (string) strstr((string) $html, 'nq-portal-nav'), $m);
    expect($html)->toContain('nq-sorot');
    $this->get('/portal/tutor')->assertOk()->assertSee('data-nq-tutor-form', false)->assertDontSee('Segera hadir'); // Fase 12 M5
    $this->get('/portal/jadwal')->assertOk();
    $this->get('/portal/hafalan')->assertOk()->assertSee('dir="rtl"', false)->assertSee('lang="ar"', false);
});

it('wali mengajukan izin pulang hanya untuk anaknya; masuk antrean diajukan dan teraudit', function () {
    hariUji('2026-12-14 08:00:00');
    $a = keluargaUji(1, '6281234500004');
    $b = keluargaUji(1, '6281234500005');

    expect(fn () => jalankan(AjukanIzinPulangWali::class, $a['user'], [
        'santri_id' => $b['anak'][0]->id, 'jenis' => 'pulang', 'keperluan' => 'Acara keluarga', 'penjemput' => 'Bapak',
        'mulai' => '2026-12-20 08:00', 'rencana_kembali' => '2026-12-22 17:00',
    ]))->toThrow(AuthorizationException::class);

    $this->actingAs($a['user'])->post(route('portal.izin'), [
        'santri_id' => $b['anak'][0]->id, // diabaikan: santri diambil dari konteks portal
        'jenis' => 'pulang', 'keperluan' => 'Acara keluarga', 'penjemput' => 'Bapak Uji',
        'mulai' => '2026-12-20 08:00', 'rencana_kembali' => '2026-12-22 17:00',
    ])->assertRedirect(route('portal.kehadiran').'#riwayat-izin')->assertSessionHas('pesan');

    $izin = IzinSantri::query()->withoutGlobalScopes()->sole();
    expect($izin->santri_id)->toBe($a['anak'][0]->id)
        ->and($izin->status)->toBe(StatusIzinSantri::Diajukan)
        ->and($izin->diajukan_oleh)->toBe($a['user']->id)
        ->and(AuditLog::query()->where('action', 'portal.ajukan_izin_pulang_wali')->exists())->toBeTrue();

    // Bentrok rentang waktu ditolak.
    $this->post(route('portal.izin'), ['jenis' => 'keluar', 'keperluan' => 'Belanja', 'penjemput' => 'Bapak Uji', 'mulai' => '2026-12-21 08:00', 'rencana_kembali' => '2026-12-21 12:00'])
        ->assertSessionHasErrors('mulai');
});

it('konfirmasi transfer wali: berkas privat, tujuan bawaan tagihan kompatibel, tabungan diverifikasi menjadi setoran', function () {
    Storage::fake('local');
    hariUji('2026-12-14 08:00:00');
    coaUji();
    $k = keluargaUji(1, '6281234500006');
    $lain = keluargaUji(1, '6281234500007'); // dibuat sebelum masuk (skop unit/TA mengikuti pengguna aktif)
    $s = $k['anak'][0];

    $this->actingAs($k['user'])->post(route('portal.transfer'), [
        'tujuan' => 'tabungan', 'tanggal_transfer' => '2026-12-14', 'jumlah_transfer' => '150.000', 'nama_pengirim' => 'Bapak Uji',
        'berkas' => UploadedFile::fake()->image('bukti.jpg', 600, 800),
    ])->assertRedirect(route('portal.tagihan').'#riwayat-transfer')->assertSessionHas('pesan');

    $bukti = BuktiTransfer::query()->withoutGlobalScopes()->sole();
    expect($bukti->tujuan)->toBe('tabungan')->and($bukti->sumber)->toBe('wali')->and($bukti->jumlah_transfer)->toBe(150_000);
    Storage::disk('local')->assertExists($bukti->berkas_path);
    expect(str_starts_with($bukti->berkas_path, 'bukti-transfer/'))->toBeTrue();

    // Bukti lama tanpa kolom tujuan tetap "tagihan" (kompatibel Fase 6/7).
    $lama = BuktiTransfer::query()->create(['unit_id' => $s->unit_id, 'santri_id' => $s->id, 'tanggal_transfer' => '2026-12-13', 'jumlah_transfer' => 50_000, 'sumber' => 'petugas', 'status' => 'menunggu']);
    expect($lama->fresh()->tujuan)->toBe('tagihan');

    $bendahara = pengguna('bendahara', [$k['unit']]);
    jalankan(VerifikasiBuktiTransfer::class, $bendahara, ['id' => $bukti->id, 'akun_kas_id' => akunUji('1112')->id]);
    expect(TabunganRekening::query()->withoutGlobalScopes()->where('santri_id', $s->id)->value('saldo'))->toBe(150_000)
        ->and($bukti->fresh()->pembayaran_id)->toBeNull()
        ->and(jurnalSemuaSeimbang())->toBeTrue();

    // Bukan anaknya → ditolak; berkas tidak tertinggal.
    expect(fn () => jalankan(KonfirmasiTransferWali::class, $k['user'], ['santri_id' => $lain['anak'][0]->id, 'tujuan' => 'tagihan', 'tanggal_transfer' => '2026-12-14', 'jumlah_transfer' => 100_000, 'berkas_path' => 'bukti-transfer/x.jpg']))
        ->toThrow(AuthorizationException::class);
    $this->post(route('portal.transfer'), ['tujuan' => 'tagihan', 'tanggal_transfer' => '2026-12-14', 'jumlah_transfer' => '5', 'berkas' => UploadedFile::fake()->image('b.jpg')])
        ->assertSessionHasErrors('jumlah_transfer');
    expect(Storage::disk('local')->allFiles('bukti-transfer'))->toHaveCount(1);
});

it('profil portal: ganti HP & sandi wajib sandi lama, HP wali ikut, sandi tidak masuk audit', function () {
    $k = keluargaUji(1, '6281234500008');

    $this->actingAs($k['user'])->post(route('portal.profil.simpan'), ['phone' => '081299990000', 'sandi_lama' => 'salah'])->assertSessionHasErrors('sandi_lama');
    $this->post(route('portal.profil.simpan'), ['phone' => '081299990000', 'password' => 'Sandi-Baru-456!', 'password_confirmation' => 'Sandi-Baru-456!', 'sandi_lama' => 'Sandi-Rahasia-123'])
        ->assertRedirect(route('portal.profil'))->assertSessionHas('pesan');

    $u = User::query()->find($k['user']->id);
    expect($u->phone)->toBe('6281299990000')
        ->and($k['wali']->fresh()->phone)->toBe('6281299990000')
        ->and(Hash::check('Sandi-Baru-456!', $u->password))->toBeTrue();

    $audit = AuditLog::query()->where('action', 'portal.perbarui_profil_portal')->sole();
    expect(json_encode($audit->after))->not->toContain('Sandi-Baru')->and(json_encode($audit->before))->not->toContain('Sandi-Rahasia');
});

/** Semua halaman baca portal tanpa parameter, supaya halaman baru otomatis ikut diuji. */
function halamanPortalAkun(): array
{
    $halaman = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r): bool => in_array('GET', $r->methods(), true) && in_array(AksesPortal::class, $r->gatherMiddleware(), true) && $r->parameterNames() === [])
        ->map(fn ($r): string => (string) $r->getName())->values()->all();
    expect($halaman)->toContain('portal', 'portal.tagihan', 'portal.tutor', 'portal.tracer');

    return $halaman;
}

it('akun tanpa santri mendapat keadaan kosong di semua halaman portal, bukan galat 500', function (User $akun) {
    $this->actingAs($akun);

    foreach (halamanPortalAkun() as $rute) {
        $r = $this->get(route($rute));
        expect($r->status())->toBe(200, $rute);
        $r->assertSee('Akun belum terhubung ke santri');
    }
})->with([
    'super admin' => fn () => admin(),
    'wali tanpa anak terhubung' => fn () => pengguna('wali_santri'),
    'santri tanpa data santri' => fn () => pengguna('santri'),
]);

it('akun alumni tanpa data alumni mendapat keadaan kosong di halaman alumni', function () {
    $this->actingAs(pengguna('alumni'));

    foreach (['portal', 'portal.berkas', 'portal.ijazah', 'portal.tracer', 'portal.profil', 'portal.pesan'] as $rute) {
        $r = $this->get(route($rute));
        expect($r->status())->toBe(200, $rute);
        $r->assertSee('Akun belum terhubung ke santri');
    }
});

it('wali alumni tanpa anak terhubung: berkas pribadinya tetap terbuka, halaman santri kosong tanpa galat', function () {
    $wali = pengguna('wali_santri');
    Alumni::query()->create(['nama' => 'Hasan Basri', 'angkatan' => 1998, 'unit_id' => unit()->id])->forceFill(['user_id' => $wali->id])->save();
    $this->actingAs($wali);
    $terbuka = ['portal.berkas', 'portal.ijazah', 'portal.tracer', 'portal.profil', 'portal.pesan'];

    foreach (halamanPortalAkun() as $rute) {
        $r = $this->get(route($rute));
        expect($r->status())->toBe(200, $rute);
        in_array($rute, [...$terbuka, 'portal.tutor'], true)
            ? $r->assertDontSee('Akun belum terhubung')
            : $r->assertSee('Akun belum terhubung ke santri');
    }
});

it('tracer tetap 404 untuk santri yang bukan alumni', function () {
    $this->actingAs(keluargaUji(1, '6281234500009')['user'])->get(route('portal.tracer'))->assertNotFound();
});
