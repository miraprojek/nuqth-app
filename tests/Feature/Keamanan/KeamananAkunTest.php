<?php

use App\Filament\Pages\Auth\Profil;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\AuditLog;
use App\Support\PengalihSesi;
use Filament\Auth\Pages\Login;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

const RAHASIA_TOTP = 'JBSWY3DPEHPK3PXP';

it('mewajibkan verifikasi dua langkah untuk peran wajib 2FA', function (string $peran) {
    $this->actingAs(pengguna($peran))
        ->get('/admin')
        ->assertRedirect('/admin/multi-factor-authentication/set-up');
})->with(['super_admin', 'bendahara', 'mudir']);

it('tidak mewajibkan 2FA untuk peran lain', function () {
    $this->actingAs(pengguna('ustadz', [unit()]))->get('/admin')->assertOk();
});

it('meminta kode TOTP saat masuk bila 2FA aktif', function () {
    $user = pengguna('bendahara', attributes: ['email' => 'bendahara@nuqth.test', 'password' => 'RahasiaKuat123', 'app_authentication_secret' => RAHASIA_TOTP]);

    $login = Livewire::test(Login::class)
        ->fillForm(['email' => 'bendahara@nuqth.test', 'password' => 'RahasiaKuat123'])
        ->call('authenticate');

    $this->assertGuest();
    expect($login->get('userUndertakingMultiFactorAuthentication'))->not->toBeNull();

    $login->set('data.multiFactor.app.code', '000000')->call('authenticate');
    $this->assertGuest();

    $login->set('data.multiFactor.app.code', app(Google2FA::class)->getCurrentOtp(RAHASIA_TOTP))->call('authenticate');
    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->last_login_at)->not->toBeNull();
});

it('membatasi percobaan masuk lima kali per menit', function () {
    pengguna('ustadz', attributes: ['email' => 'ustadz@nuqth.test', 'password' => 'RahasiaKuat123']);

    $login = Livewire::test(Login::class);

    foreach (range(1, 5) as $_) {
        $login->fillForm(['email' => 'ustadz@nuqth.test', 'password' => 'salah'])->call('authenticate')->assertHasFormErrors(['email']);
    }

    $login->fillForm(['email' => 'ustadz@nuqth.test', 'password' => 'RahasiaKuat123'])->call('authenticate');

    $this->assertGuest();
});

it('menolak santri, wali santri, dan alumni masuk panel admin', function (string $peran) {
    pengguna($peran, attributes: ['email' => "{$peran}@nuqth.test", 'password' => 'RahasiaKuat123']);

    Livewire::test(Login::class)
        ->fillForm(['email' => "{$peran}@nuqth.test", 'password' => 'RahasiaKuat123'])
        ->call('authenticate')
        ->assertHasFormErrors(['email']);

    $this->assertGuest();
})->with(['santri', 'wali_santri', 'alumni']);

it('memaksa ganti sandi sebelum memakai panel', function () {
    $ustadz = pengguna('ustadz', [unit()], ['wajib_ganti_sandi' => true, 'password' => 'SandiLama123']);

    $this->actingAs($ustadz)->get('/admin/kalender-akademik')->assertRedirect('/admin/profile');
    $this->get('/admin/profile')->assertOk();

    Livewire::test(Profil::class)
        ->fillForm(['currentPassword' => 'SandiLama123', 'password' => 'SandiBaru2026', 'passwordConfirmation' => 'SandiBaru2026'])
        ->call('save')
        ->assertHasNoFormErrors();

    $ustadz->refresh();
    expect($ustadz->wajib_ganti_sandi)->toBeFalse()
        ->and(Hash::check('SandiBaru2026', $ustadz->password))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'akun.ubah_profil_sendiri')->exists())->toBeTrue()
        ->and(json_encode(AuditLog::query()->pluck('after')))->not->toContain('SandiBaru2026');

    // Livewire::test tidak membawa sesi HTTP, jadi hash sandi baru tidak tersimpan di sesi uji; mulai sesi baru.
    session()->forget('password_hash_web');
    $this->actingAs($ustadz)->get('/admin/kalender-akademik')->assertOk();
});

it('Super Admin dapat masuk sebagai pengguna lain, tercatat, lalu kembali', function () {
    $admin = admin();
    $ustadz = pengguna('ustadz', [unit()]);

    $this->actingAs($admin);

    Livewire::test(ListUsers::class)
        ->callTableAction('masukSebagai', $ustadz)
        ->assertRedirect('/admin');

    $this->assertAuthenticatedAs($ustadz);
    expect(PengalihSesi::sedangAktif())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'akun.masuk_sebagai')->sole()->user_id)->toBe($admin->id);

    $this->get('/admin')->assertOk()->assertSee('Kembali ke akun saya');

    $this->post('/admin/masuk-sebagai/kembali')->assertRedirect('/admin/pengguna');

    $this->assertAuthenticatedAs($admin);
    expect(PengalihSesi::sedangAktif())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'akun.akhiri_masuk_sebagai')->exists())->toBeTrue();
});

it('tidak dapat masuk sebagai Super Admin lain', function () {
    $admin = admin();
    $lain = admin();

    $this->actingAs($admin);

    Livewire::test(ListUsers::class)->assertTableActionHidden('masukSebagai', $lain);
});

it('menolak kembali dari masuk sebagai bila tidak sedang memakainya', function () {
    $this->actingAs(pengguna('ustadz', [unit()]))->post('/admin/masuk-sebagai/kembali')->assertForbidden();
});
