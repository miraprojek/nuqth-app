<?php

use App\Models\AuditLog;
use App\Models\FeatureFlag;
use App\Models\Jadwal;
use App\Models\KalenderEvent;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\Pegawai;
use App\Models\Santri;
use App\Models\Setting;
use App\Models\TahunAjaran;
use App\Models\Unit;
use App\Models\User;
use App\Models\Wali;
use App\Models\Yayasan;
use App\Support\Peran;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ProductionSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

it('ProductionSeeder mengisi pengaturan & modul bawaan tanpa menimpa nilai yang ada', function () {
    Setting::create(['key' => 'istilah.santri', 'value' => 'Siswa']);

    $this->seed(ProductionSeeder::class);
    $this->seed(ProductionSeeder::class);

    expect(Setting::count())->toBe(count(config('nuqth.settings')))
        ->and(FeatureFlag::count())->toBe(count(config('nuqth.modules')))
        ->and(istilah('santri'))->toBe('Siswa');
});

it('DatabaseSeeder membuat admin demo dan mencatat perubahan identitas di audit', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = User::where('email', config('nuqth.demo.admin_email'))->sole();

    expect($admin->isActive())->toBeTrue()
        ->and(pengaturan('pondok.nama'))->toContain('Demo')
        ->and(AuditLog::where('action', 'sistem.ubah_pengaturan')->where('channel', 'system')->exists())->toBeTrue();
});

it('ProductionSeeder membuat peran & izin bawaan tanpa menimpa kustomisasi pondok', function () {
    $this->seed(ProductionSeeder::class);

    $ustadz = Role::findByName('ustadz');
    $ustadz->givePermissionTo('kalender.create');

    $this->seed(ProductionSeeder::class);

    expect(Role::count())->toBe(count(config('nuqth_izin.peran')))
        ->and(Permission::count())->toBe(count(Peran::semuaIzin()))
        ->and($ustadz->fresh()->hasPermissionTo('kalender.create'))->toBeTrue()
        ->and(Yayasan::count())->toBe(1);
});

it('DemoSeeder membuat unit, tahun ajaran, agenda, akun per peran, dan data master Fase 2 secara idempoten', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $peran = array_keys(config('nuqth_izin.peran'));

    foreach ($peran as $slug) {
        expect(User::role($slug)->count())->toBeGreaterThanOrEqual(1, "Akun contoh untuk {$slug}");
    }

    expect(Unit::count())->toBe(3)
        ->and(TahunAjaran::query()->where('is_aktif', true)->count())->toBe(3)
        ->and(KalenderEvent::count())->toBeGreaterThan(0)
        ->and(User::query()->where('email', 'ustadz@nuqth.test')->sole()->units()->count())->toBe(1)
        ->and(User::role('super_admin')->count())->toBe(1);

    // Fase 2: data master demo.
    expect(Kelas::query()->count())->toBe(18)
        ->and(Santri::query()->count())->toBe(540)
        ->and(Wali::query()->count())->toBe(700)
        ->and(Pegawai::query()->where('jenis', 'ustadz')->count())->toBe(45)
        ->and(KelasSantri::query()->where('status', 'aktif')->count())->toBe(540)
        ->and(Jadwal::query()->count())->toBeGreaterThan(0)
        ->and(Wali::query()->has('santri', '>', 1)->count())->toBeGreaterThan(0)
        ->and(Pegawai::query()->whereHas('user', fn ($query) => $query->where('email', 'wali-kelas@nuqth.test'))->sole()->kelasPerwalian()->exists())->toBeTrue();

    foreach (Kelas::query()->get() as $kelas) {
        expect($kelas->jumlahAnggotaAktif())->toBe(30);
    }
});
