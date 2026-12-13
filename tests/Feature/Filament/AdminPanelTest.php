<?php

use App\Agent\Channel;
use App\Filament\Pages\ModulAktif;
use App\Filament\Pages\PengaturanPondok;
use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Filament\Resources\AuditLogs\Pages\ViewAuditLog;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\FeatureFlags;
use App\Support\Settings;
use Livewire\Livewire;

it('menampilkan halaman login admin dengan nama pondok dari pengaturan', function () {
    $this->get('/admin/login')->assertOk()->assertSee('Pondok Pesantren');

    app(Settings::class)->set('pondok.nama', 'PP Login Uji');

    $this->get('/admin/login')->assertOk()->assertSee('PP Login Uji');
});

it('mengalihkan tamu ke halaman login', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

it('mengizinkan admin aktif masuk ke dasbor', function () {
    $this->actingAs(admin())->get('/admin')->assertOk();
});

it('menolak user nonaktif', function () {
    $this->actingAs(User::factory()->nonaktif()->create())->get('/admin')->assertForbidden();
});

it('menampilkan menu Sistem & Pengaturan', function () {
    $this->actingAs(admin())
        ->get('/admin/pengaturan-pondok')
        ->assertOk()
        ->assertSee('Pengaturan Pondok')
        ->assertSee('Modul Aktif')
        ->assertSee('Riwayat Aktivitas');
});

it('menyimpan istilah dari halaman pengaturan dan tercatat di audit', function () {
    $user = admin();
    $this->actingAs($user);

    Livewire::test(PengaturanPondok::class)
        ->assertSchemaStateSet(['istilah.santri' => 'Santri'], 'form')
        ->fillForm(['pondok.nama' => 'PP Al-Uji', 'istilah.santri' => 'Siswa'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Pengaturan disimpan');

    expect(istilah('santri'))->toBe('Siswa')
        ->and(pengaturan('pondok.nama'))->toBe('PP Al-Uji');

    $log = AuditLog::sole();

    expect($log->user_id)->toBe($user->id)
        ->and($log->channel)->toBe(Channel::Web)
        ->and($log->after)->toMatchArray(['istilah.santri' => 'Siswa', 'pondok.nama' => 'PP Al-Uji']);
});

it('menampilkan galat validasi di form pengaturan', function () {
    $this->actingAs(admin());

    Livewire::test(PengaturanPondok::class)
        ->fillForm(['istilah.santri' => ''])
        ->call('save')
        ->assertHasFormErrors(['istilah.santri' => 'required']);

    expect(AuditLog::count())->toBe(0);
});

it('menyalakan modul dari halaman Modul Aktif', function () {
    $this->actingAs(admin());

    Livewire::test(ModulAktif::class)
        ->fillForm(['modules.bos' => true])
        ->call('save')
        ->assertNotified('1 modul diperbarui');

    expect(app(FeatureFlags::class)->enabled('bos'))->toBeTrue()
        ->and(AuditLog::where('action', 'sistem.ubah_modul_aktif')->count())->toBe(1);
});

it('menampilkan riwayat aktivitas hanya-baca', function () {
    $this->actingAs(admin());

    Livewire::test(PengaturanPondok::class)
        ->fillForm(['istilah.wali' => 'Orang Tua'])
        ->call('save');

    $log = AuditLog::sole();

    Livewire::test(ListAuditLogs::class)
        ->assertCanSeeTableRecords([$log])
        ->assertActionDoesNotExist('create');

    Livewire::test(ViewAuditLog::class, ['record' => $log->getKey()])
        ->assertOk()
        ->assertSee('Orang Tua');
});
