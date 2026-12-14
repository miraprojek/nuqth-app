<?php

use App\Enums\StatusRapor;
use App\Enums\StatusUjian;
use App\Models\AbsensiWajah;
use App\Models\AuditLog;
use App\Models\FaceEmbedding;
use App\Models\FeatureFlag;
use App\Models\Halaqah;
use App\Models\Jadwal;
use App\Models\KalenderEvent;
use App\Models\KamarPenghuni;
use App\Models\KartuRfid;
use App\Models\KedatanganSantri;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\LaporanPerundungan;
use App\Models\Nilai;
use App\Models\Pegawai;
use App\Models\PengaturanRapor;
use App\Models\PerangkatAbsen;
use App\Models\PersetujuanData;
use App\Models\Rapor;
use App\Models\Remedial;
use App\Models\Santri;
use App\Models\SetoranHafalan;
use App\Models\Setting;
use App\Models\Skl;
use App\Models\Soal;
use App\Models\SuratPanggilan;
use App\Models\TahfidzCapaian;
use App\Models\TahunAjaran;
use App\Models\TempelRfid;
use App\Models\Tugas;
use App\Models\Ujian;
use App\Models\UksKunjungan;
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
        ->and(Pegawai::query()->where('jenis', 'ustadz')->count())->toBe(46) // 45 + akun musyrif@ (Fase 5)
        ->and(KelasSantri::query()->where('status', 'aktif')->count())->toBe(540)
        ->and(Jadwal::query()->count())->toBeGreaterThan(0)
        ->and(Wali::query()->has('santri', '>', 1)->count())->toBeGreaterThan(0)
        ->and(Pegawai::query()->whereHas('user', fn ($query) => $query->where('email', 'wali-kelas@nuqth.test'))->sole()->kelasPerwalian()->exists())->toBeTrue();

    foreach (Kelas::query()->get() as $kelas) {
        expect($kelas->jumlahAnggotaAktif())->toBe(30);
    }

    // Fase 3B: wajah, lokasi, perangkat (tetap sekali walau seeder dijalankan dua kali).
    expect(PerangkatAbsen::query()->withoutGlobalScopes()->count())->toBe(2)
        ->and(AbsensiWajah::query()->withoutGlobalScopes()->where('status_persetujuan', 'menunggu')->count())->toBe(6)
        ->and(AbsensiWajah::query()->withoutGlobalScopes()->where('flag_fakegps', true)->count())->toBe(2)
        ->and(FaceEmbedding::query()->count())->toBeGreaterThan(100)
        ->and(KartuRfid::query()->withoutGlobalScopes()->where('pemilik_type', 'santri')->count())->toBe(60)
        ->and(TempelRfid::query()->withoutGlobalScopes()->count())->toBeGreaterThan(200)
        ->and(KedatanganSantri::query()->withoutGlobalScopes()->where('terlambat', true)->count())->toBeGreaterThan(0)
        ->and(PersetujuanData::query()->where('status', 'dicabut')->count())->toBe(1)
        ->and(pengaturan('absensi.geofence'))->toHaveCount(2);

    // Fase 4: akademik & rapor (alur lengkap satu kelas perwalian; tetap sekali walau seeder dua kali).
    $perwalian = Pegawai::query()->whereHas('user', fn ($query) => $query->where('email', 'wali-kelas@nuqth.test'))->sole()->kelasPerwalian()->firstOrFail();
    expect(Nilai::query()->withoutGlobalScopes()->count())->toBeGreaterThan(5000)
        ->and(PengaturanRapor::query()->withoutGlobalScopes()->where('template', 'diniyah')->count())->toBe(1)
        ->and(Rapor::query()->withoutGlobalScopes()->where('kelas_id', $perwalian->id)->where('status', StatusRapor::Terbit->value)->count())->toBe(30)
        ->and(Remedial::query()->withoutGlobalScopes()->count())->toBeGreaterThan(0)
        ->and(Skl::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(Soal::query()->withoutGlobalScopes()->count())->toBe(8)
        ->and(Ujian::query()->withoutGlobalScopes()->where('status', StatusUjian::Selesai->value)->whereNotNull('analisis')->count())->toBe(1)
        ->and(Ujian::query()->withoutGlobalScopes()->where('status', StatusUjian::Terbit->value)->count())->toBe(1)
        ->and(Tugas::query()->withoutGlobalScopes()->count())->toBe(2);

    // Fase 5: pembinaan (tetap sekali walau seeder dua kali).
    expect(Halaqah::query()->withoutGlobalScopes()->count())->toBe(2)
        ->and(SetoranHafalan::query()->withoutGlobalScopes()->count())->toBeGreaterThan(1000)
        ->and(TahfidzCapaian::query()->where('juz_penuh', '>=', 2)->count())->toBeGreaterThan(0)
        ->and(KamarPenghuni::query()->whereNull('selesai')->count())->toBeGreaterThan(0)
        ->and(SuratPanggilan::query()->withoutGlobalScopes()->where('otomatis', true)->where('status', 'terbit')->count())->toBeGreaterThanOrEqual(1)
        ->and(UksKunjungan::query()->withoutGlobalScopes()->where('prioritas', true)->count())->toBe(2)
        ->and(LaporanPerundungan::query()->withoutGlobalScopes()->count())->toBe(2);
});
