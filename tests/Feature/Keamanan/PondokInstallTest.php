<?php

use App\Models\Akun;
use App\Models\AuditLog;
use App\Models\Unit;
use App\Models\User;
use App\Models\Yayasan;
use App\Support\Peran;
use App\Support\Settings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

afterEach(fn () => putenv('NUQTH_ADMIN_PASSWORD'));

function opsiPasang(array $ubah = []): array
{
    return [
        '--no-interaction' => true, '--nama' => 'Pondok Uji', '--yayasan' => 'Yayasan Uji', '--alamat' => 'Jl. Uji 1',
        '--unit-kode' => 'SMP', '--unit-nama' => 'SMP Uji', '--unit-jenjang' => 'smp',
        '--admin-nama' => 'Admin Uji', '--admin-email' => 'admin@uji.test', ...$ubah,
    ];
}

it('memasang identitas, COA, unit pertama, dan Super Admin tanpa interaksi', function () {
    putenv('NUQTH_ADMIN_PASSWORD=SandiUji12345');

    expect(Artisan::call('pondok:install', opsiPasang()))->toBe(0)
        ->and(Artisan::output())->not->toContain('SandiUji12345')->toContain('Super Admin: dibuat.');

    $admin = User::query()->where('email', 'admin@uji.test')->sole();
    expect($admin->isSuperAdmin())->toBeTrue()->and($admin->wajib_ganti_sandi)->toBeTrue()->and(Hash::check('SandiUji12345', $admin->password))->toBeTrue()
        ->and(app(Settings::class)->get('pondok.nama'))->toBe('Pondok Uji')->and(Yayasan::current()->nama)->toBe('Yayasan Uji')
        ->and(Unit::query()->pluck('kode')->all())->toBe(['SMP'])->and(Akun::query()->count())->toBeGreaterThan(20)
        ->and(AuditLog::query()->get()->toJson())->not->toContain('SandiUji12345');
});

it('aman dijalankan dua kali: tidak menggandakan atau menimpa apa pun', function () {
    Artisan::call('pondok:install', opsiPasang());
    preg_match('/Sandi sementara \(hanya tampil sekali\): (\S+)/', Artisan::output(), $m);
    $admin = User::query()->where('email', 'admin@uji.test')->sole();
    expect(Hash::check($m[1] ?? '', $admin->password))->toBeTrue();
    $jumlah = fn (): array => [User::query()->count(), Unit::query()->count(), Akun::query()->count(), AuditLog::query()->count()];
    $awal = $jumlah();

    expect(Artisan::call('pondok:install', opsiPasang(['--nama' => 'Nama Lain', '--yayasan' => 'Lain', '--unit-kode' => 'SMA', '--admin-email' => 'lain@uji.test'])))->toBe(0)
        ->and(Artisan::output())->toContain('Super Admin: sudah ada, dilewati.')->not->toContain('Sandi sementara')
        ->and($jumlah())->toBe($awal)
        ->and(app(Settings::class)->get('pondok.nama'))->toBe('Pondok Uji')
        ->and($admin->fresh()->password)->toBe($admin->password);
});

it('membatalkan semuanya bila ada isian yang salah atau kosong', function (array $ubah, string $pesan) {
    expect(Artisan::call('pondok:install', opsiPasang($ubah)))->toBe(1)->and(Artisan::output())->toContain($pesan)
        ->and(User::role(Peran::SUPER_ADMIN)->count())->toBe(0)->and(Unit::query()->count())->toBe(0)
        ->and(app(Settings::class)->get('pondok.nama'))->toBe(config('nuqth.settings')['pondok.nama']);
})->with([
    'email salah' => [['--admin-email' => 'bukan-email'], 'email:'],
    'email kosong' => [['--admin-email' => null], 'email:'],
    'jenjang salah' => [['--unit-jenjang' => 'tk-aneh'], 'jenjang:'],
    'nama kosong' => [['--nama' => null], 'values.pondok.nama:'],
]);

it('bertanya langkah demi langkah saat interaktif', function () {
    $this->artisan('pondok:install', ['--unit-jenjang' => 'smp'])
        ->expectsQuestion('Nama pondok', 'Pondok Tanya')->expectsQuestion('Alamat pondok', '')->expectsQuestion('Nama yayasan', '')
        ->expectsQuestion('Kode unit pertama', 'SMP')->expectsQuestion('Nama unit pertama', 'SMP Tanya')
        ->expectsQuestion('Nama Super Admin', 'Admin')->expectsQuestion('Email Super Admin', 'tanya@uji.test')
        ->assertExitCode(0);

    expect(User::query()->where('email', 'tanya@uji.test')->exists())->toBeTrue();
});

it('menolak memasang tanpa APP_KEY', function () {
    config(['app.key' => '']);
    $this->artisan('pondok:install', opsiPasang())->expectsOutputToContain('APP_KEY kosong')->assertExitCode(1);
});
