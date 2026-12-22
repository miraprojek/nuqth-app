<?php

use App\Actions\Akun\HapusPasskey;
use App\Filament\Pages\Auth\MasukTerpadu;
use App\Models\AuditLog;
use App\Models\KodeMasuk;
use App\Models\TautanSandi;
use App\Models\User;
use App\Notifications\Akun\KodeMasukEmail;
use App\Notifications\Akun\TautanSetelUlangSandi;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as UserGoogle;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Spatie\LaravelPasskeys\Models\Passkey;

const SANDI_UJI = 'RahasiaKuat123';
const TOTP_UJI = 'JBSWY3DPEHPK3PXP';

function masukSandi(string $identitas, string $sandi = SANDI_UJI): Testable
{
    return Livewire::test(MasukTerpadu::class)->set('data.email', $identitas)->set('data.password', $sandi)->call('authenticate');
}

function santriBerakun(string $nisn = '0012345678'): User
{
    $user = pengguna('santri', attributes: ['email' => 'santri@nuqth.test', 'password' => SANDI_UJI]);
    santriUji(unit('SNT'), attrs: ['nisn' => $nisn, 'user_id' => $user->id]);

    return $user;
}

function kodeDariEmail(User $user): string
{
    $kode = null;
    Notification::assertSentTo($user, KodeMasukEmail::class, function (KodeMasukEmail $n) use ($user, &$kode): bool {
        preg_match('/\*\*(\d{6})\*\*/', implode("\n", $n->toMail($user)->introLines), $m);
        $kode = $m[1] ?? null;

        return $kode !== null;
    });

    return (string) $kode;
}

// ---- Tampilan --------------------------------------------------------------------------------------------------

it('menampilkan halaman masuk terpadu sesuai referensi', function () {
    $this->get('/admin/login')->assertOk()
        ->assertSee('Email / NISN / NIP / No. HP')
        ->assertSee('Assalamu’alaikum')
        ->assertSee('dir="rtl" lang="ar"', false)
        ->assertSee('Masuk ke Dashboard')
        ->assertSee('Lupa kata sandi?')
        ->assertSee('Masuk dengan sidik jari / wajah')
        ->assertSee('Masuk dengan Google')
        ->assertSee('Masuk dengan kode email')
        ->assertSee(route('spmb.daftar'), false)
        ->assertSee(route('publik.privasi'), false)
        ->assertSee(route('publik.hapus-data'), false)
        ->assertDontSee('whatsapp', false)
        ->assertDontSee('WhatsApp');
});

it('mengalihkan GET /portal/masuk ke halaman masuk tunggal', function () {
    $this->get('/portal/masuk')->assertRedirect(route('filament.admin.auth.login'));
});

// ---- Identitas & tujuan ----------------------------------------------------------------------------------------

it('mengenali email, nomor HP berbagai format, NIY, dan NUPTK untuk staf', function (string $identitas) {
    $pegawai = ustadzUji(unit());
    $pegawai->forceFill(['niy' => '19900101', 'nuptk' => '1234567890123456'])->save();
    $user = $pegawai->user;
    $user->forceFill(['email' => 'ustadz@nuqth.test', 'phone' => '6281234500009', 'password' => SANDI_UJI])->save();

    masukSandi($identitas)->assertHasNoErrors()->assertRedirect('/admin');
    $this->assertAuthenticatedAs($user);
})->with(['USTADZ@nuqth.test', '0812-3450-0009', '+62 812 3450 0009', '81234500009', '19900101', '1234567890123456']);

it('santri masuk dengan NISN dan diarahkan ke portal', function () {
    $user = santriBerakun();

    masukSandi('0012345678')->assertRedirect(route('portal'));
    $this->assertAuthenticatedAs($user);
    expect(AuditLog::query()->where('action', 'akun.masuk')->where('user_id', $user->id)->exists())->toBeTrue();
});

it('wali masuk dengan nomor HP dan diarahkan ke portal', function () {
    $user = pengguna('wali_santri', attributes: ['email' => 'wali@nuqth.test', 'phone' => '6281234500001', 'password' => SANDI_UJI]);

    masukSandi('0812 3450 0001')->assertRedirect(route('portal'));
    $this->assertAuthenticatedAs($user);
});

it('memberi pesan gagal yang sama untuk akun tak dikenal dan sandi salah', function () {
    pengguna('ustadz', [unit()], ['email' => 'ustadz@nuqth.test', 'password' => SANDI_UJI]);

    $a = masukSandi('tidak-ada@nuqth.test')->errors()->get('data.email');
    $b = masukSandi('ustadz@nuqth.test', 'salah-sandi')->errors()->get('data.email');

    expect($a)->toBe($b)->toBe(['Identitas atau kata sandi tidak cocok.']);
    $this->assertGuest();
    expect(AuditLog::query()->where('action', 'akun.masuk_gagal')->count())->toBeGreaterThanOrEqual(2);
});

it('menolak akun staf dan alumni yang nonaktif', function (string $peran, array $attr) {
    pengguna($peran, [unit()], ['email' => 'x@nuqth.test', 'password' => SANDI_UJI, ...$attr]);

    masukSandi('x@nuqth.test')->assertHasErrors(['data.email']);
    $this->assertGuest();
})->with([['ustadz', ['status' => 'nonaktif']], ['alumni', ['status' => 'nonaktif']]]);

it('membawa alumni aktif ke Portal (D-185)', function () {
    $user = pengguna('alumni', attributes: ['email' => 'alumni@nuqth.test', 'password' => SANDI_UJI]);

    masukSandi('alumni@nuqth.test')->assertHasNoErrors()->assertRedirect(route('portal'));
    $this->assertAuthenticatedAs($user);
});

it('staf ber-TOTP tetap mendapat tantangan kode aplikasi', function () {
    $user = pengguna('bendahara', attributes: ['email' => 'bendahara@nuqth.test', 'password' => SANDI_UJI, 'app_authentication_secret' => TOTP_UJI]);

    $login = masukSandi('bendahara@nuqth.test');
    $this->assertGuest();
    expect($login->get('userUndertakingMultiFactorAuthentication'))->not->toBeNull();

    $login->set('data.multiFactor.app.code', app(Google2FA::class)->getCurrentOtp(TOTP_UJI))->call('authenticate');
    $this->assertAuthenticatedAs($user);
});

it('POST lama /portal/masuk tetap jalan tetapi tidak melewati TOTP', function () {
    $wali = pengguna('wali_santri', attributes: ['email' => 'wali@nuqth.test', 'phone' => '6281234500001', 'password' => SANDI_UJI]);
    $this->post(route('portal.masuk.kirim'), ['identitas' => '081234500001', 'password' => SANDI_UJI])->assertRedirect(route('portal'));
    $this->assertAuthenticatedAs($wali);
    auth()->logout();

    $wali->forceFill(['app_authentication_secret' => TOTP_UJI])->save();
    $this->post(route('portal.masuk.kirim'), ['identitas' => 'wali@nuqth.test', 'password' => SANDI_UJI])->assertRedirect(route('filament.admin.auth.login'));
    $this->assertGuest();
});

// ---- Kode email ------------------------------------------------------------------------------------------------

it('mengirim kode email ter-hash, sekali pakai, lalu masuk', function () {
    Notification::fake();
    $user = pengguna('ustadz', [unit()], ['email' => 'ustadz@nuqth.test', 'password' => SANDI_UJI]);

    $lw = Livewire::test(MasukTerpadu::class)->call('pilihMode', 'kode')->set('identitasKode', 'ustadz@nuqth.test')->call('kirimKode')
        ->assertSet('kodeTerkirim', true)->assertSee('Bila akun terdaftar');
    $kode = kodeDariEmail($user);
    $catatan = KodeMasuk::query()->sole();

    expect($catatan->kode_hash)->not->toBe($kode)->and(Hash::check($kode, $catatan->kode_hash))->toBeTrue()
        ->and($catatan->kedaluwarsa_pada->diffInMinutes(now(), true))->toBeLessThanOrEqual(10)
        ->and(json_encode(AuditLog::query()->get()->toArray()))->not->toContain($kode);

    $lw->set('otp', $kode)->call('verifikasiKode')->assertRedirect('/admin');
    $this->assertAuthenticatedAs($user);

    auth()->logout();
    Livewire::test(MasukTerpadu::class)->set('identitasKode', 'ustadz@nuqth.test')->set('otp', $kode)->call('verifikasiKode')->assertHasErrors(['otp']);
    $this->assertGuest();
});

it('kode email menjawab generik untuk akun tak dikenal dan dibatasi', function () {
    Notification::fake();

    foreach (range(1, 3) as $_) {
        Livewire::test(MasukTerpadu::class)->set('identitasKode', 'hantu@nuqth.test')->call('kirimKode')->assertHasNoErrors()->assertSee('Bila akun terdaftar');
    }

    Livewire::test(MasukTerpadu::class)->set('identitasKode', 'hantu@nuqth.test')->call('kirimKode')->assertHasErrors(['identitasKode']);
    Notification::assertNothingSent();
    expect(KodeMasuk::query()->count())->toBe(0);
});

it('kode email hangus setelah 5 kali salah dan setelah 10 menit', function () {
    Notification::fake();
    $user = pengguna('ustadz', [unit()], ['email' => 'ustadz@nuqth.test']);

    Livewire::test(MasukTerpadu::class)->set('identitasKode', 'ustadz@nuqth.test')->call('kirimKode');
    $kode = kodeDariEmail($user);
    $salah = $kode === '000000' ? '111111' : '000000';

    foreach (range(1, 5) as $_) {
        Livewire::test(MasukTerpadu::class)->set('identitasKode', 'ustadz@nuqth.test')->set('otp', $salah)->call('verifikasiKode')->assertHasErrors(['otp']);
    }
    Livewire::test(MasukTerpadu::class)->set('identitasKode', 'ustadz@nuqth.test')->set('otp', $kode)->call('verifikasiKode')->assertHasErrors(['otp']);
    $this->assertGuest();

    KodeMasuk::query()->delete();
    $this->travelTo(now()->addMinutes(20)); // lepas dari pembatas kirim
    Livewire::test(MasukTerpadu::class)->set('identitasKode', 'ustadz@nuqth.test')->call('kirimKode');
    $kodeBaru = KodeMasuk::query()->sole();
    $this->travelTo(now()->addMinutes(11));
    expect($kodeBaru->fresh()->kedaluwarsa_pada->isPast())->toBeTrue();
});

it('kode email untuk staf ber-TOTP tetap meminta kode aplikasi', function () {
    Notification::fake();
    $user = pengguna('bendahara', attributes: ['email' => 'bendahara@nuqth.test', 'app_authentication_secret' => TOTP_UJI]);

    Livewire::test(MasukTerpadu::class)->set('identitasKode', 'bendahara@nuqth.test')->call('kirimKode');
    Livewire::test(MasukTerpadu::class)->set('identitasKode', 'bendahara@nuqth.test')->set('otp', kodeDariEmail($user))->call('verifikasiKode')
        ->assertRedirect(route('filament.admin.auth.login'));
    $this->assertGuest();

    $lw = Livewire::test(MasukTerpadu::class)->assertSee('Verifikasi dua langkah');
    $lw->set('kodeDuaLangkah', '000000')->call('verifikasiDuaLangkah')->assertHasErrors(['kodeDuaLangkah']);
    $this->assertGuest();

    $lw->set('kodeDuaLangkah', app(Google2FA::class)->getCurrentOtp(TOTP_UJI))->call('verifikasiDuaLangkah')->assertRedirect('/admin');
    $this->assertAuthenticatedAs($user);
});

// ---- Lupa sandi ------------------------------------------------------------------------------------------------

it('lupa sandi mengirim tautan sekali pakai tanpa membocorkan akun', function () {
    Notification::fake();
    $user = santriBerakun();

    Livewire::test(MasukTerpadu::class)->call('pilihMode', 'lupa')->set('identitasLupa', '0012345678')->call('mintaSetelUlang')->assertSee('Bila akun terdaftar');
    Livewire::test(MasukTerpadu::class)->set('identitasLupa', 'hantu@nuqth.test')->call('mintaSetelUlang')->assertSee('Bila akun terdaftar');

    $url = null;
    Notification::assertSentTo($user, TautanSetelUlangSandi::class, function (TautanSetelUlangSandi $n) use ($user, &$url): bool {
        $url = $n->toMail($user)->actionUrl;

        return true;
    });
    Notification::assertCount(1);
    expect(TautanSandi::query()->where('tujuan', 'lupa_sandi')->count())->toBe(1);

    $this->get($url)->assertOk()->assertSee('Sandi baru');
    $this->post($url, ['password' => 'SandiBaru-2027', 'password_confirmation' => 'SandiBaru-2027'])->assertRedirect(route('filament.admin.auth.login'));
    expect(Hash::check('SandiBaru-2027', $user->fresh()->password))->toBeTrue();
    $this->get($url)->assertSee('Tautan tidak berlaku');
});

// ---- Google ----------------------------------------------------------------------------------------------------

it('tombol Google jujur saat kredensial kosong (tanpa galat 500)', function () {
    config(['services.google.client_id' => null, 'services.google.client_secret' => null]);

    $this->get(route('masuk.google'))->assertRedirect(route('filament.admin.auth.login'))->assertSessionHas('galat_masuk');
    $this->get('/admin/login')->assertOk()->assertSee('belum diaktifkan oleh admin pondok');
});

it('Google hanya masuk ke akun yang sudah ditautkan; akun ber-TOTP tetap diminta kode', function () {
    config(['services.google.client_id' => 'id-uji', 'services.google.client_secret' => 'rahasia-uji']);
    $google = (new UserGoogle)->map(['id' => 'g-123', 'email' => 'guru@gmail.com']);
    Socialite::shouldReceive('driver->user')->andReturn($google);

    $user = pengguna('ustadz', [unit()], ['email' => 'guru@gmail.com']);

    $this->withSession(['nq_google_mode' => 'masuk'])->get(route('masuk.google.kembali'))
        ->assertRedirect(route('filament.admin.auth.login'))->assertSessionHas('galat_masuk');
    $this->assertGuest();

    $user->forceFill(['google_id' => 'g-123'])->save();
    $this->withSession(['nq_google_mode' => 'masuk'])->get(route('masuk.google.kembali'))->assertRedirect('/admin');
    $this->assertAuthenticatedAs($user);
    auth()->logout();

    $user->forceFill(['app_authentication_secret' => TOTP_UJI])->save();
    $this->withSession(['nq_google_mode' => 'masuk'])->get(route('masuk.google.kembali'))->assertRedirect(route('filament.admin.auth.login'));
    $this->assertGuest();
});

it('menautkan dan melepas Google lewat Keamanan Akun (teraudit)', function () {
    config(['services.google.client_id' => 'id-uji', 'services.google.client_secret' => 'rahasia-uji']);
    Socialite::shouldReceive('driver->user')->andReturn((new UserGoogle)->map(['id' => 'g-9', 'email' => 'saya@gmail.com']));
    $user = pengguna('ustadz', [unit()]);

    $this->actingAs($user)->withSession(['nq_google_mode' => 'tautkan:'.$user->id, 'nq_google_kembali' => '/admin/profile'])
        ->get(route('masuk.google.kembali'))->assertRedirect('/admin/profile')->assertSessionHas('pesan_keamanan');
    expect($user->fresh()->google_id)->toBe('g-9');

    $this->post(route('akun.keamanan.google.lepas'))->assertRedirect();
    expect($user->fresh()->google_id)->toBeNull()
        ->and(AuditLog::query()->whereIn('action', ['akun.tautkan_google', 'akun.lepas_google'])->count())->toBe(2);
});

// ---- Sidik jari / wajah ----------------------------------------------------------------------------------------

it('passkey menolak alamat IP dengan pesan jujur dan respons palsu tanpa masuk', function () {
    $this->postJson('http://127.0.0.1/masuk/passkey/opsi')->assertStatus(422)->assertJsonFragment(['message' => 'Sidik jari/wajah membutuhkan alamat berupa nama domain (mis. localhost atau domain pondok), bukan alamat IP.']);

    $this->postJson('http://localhost/masuk/passkey/opsi')->assertOk()->assertJsonPath('opsi.userVerification', 'required');
    $this->postJson('http://localhost/masuk/passkey', ['passkey' => '{"id":"x","rawId":"eA","type":"public-key","response":{}}'])->assertStatus(422);
    $this->assertGuest();
});

it('hanya pemilik yang bisa menghapus perangkat sidik jari/wajah', function () {
    $pemilik = pengguna('ustadz', [unit()]);
    $lain = pengguna('ustadz', [unit('TMA')]);
    $id = DB::table('passkeys')->insertGetId(['authenticatable_id' => $pemilik->id, 'name' => 'HP Uji', 'credential_id' => 'abc', 'data' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    $passkey = (object) ['id' => $id];

    expect(jalankan(HapusPasskey::class, $lain, ['passkey_id' => $passkey->id])->isOk())->toBeFalse();
    $this->actingAs($pemilik)->delete(route('akun.keamanan.passkey.hapus', $passkey->id))->assertRedirect();
    expect(Passkey::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'akun.hapus_passkey')->exists())->toBeTrue();
});

it('menampilkan Keamanan Akun di profil panel dan portal', function () {
    $this->actingAs(pengguna('ustadz', [unit()]))->get('/admin/profile')->assertOk()->assertSee('Keamanan Akun')->assertSee('Perangkat sidik jari / wajah');
    auth()->logout();

    $this->actingAs(santriBerakun())->get(route('portal.profil'))->assertOk()->assertSee('Keamanan Akun');
});
