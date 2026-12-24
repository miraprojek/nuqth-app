<?php

use App\Checkers\PenandaKerja;
use App\Filament\Pages\Mutu\RaporPondokPage;
use App\Models\AdministrasiUstadz;
use App\Models\DokumenResmi;
use App\Models\RaporPondokSnapshot;
use App\Models\RktProgram;
use App\Models\Santri;
use App\Models\Sop;
use App\Models\Supervisi;
use App\Models\SupervisiInstrumen;
use App\Models\TracerRespon;
use App\Models\User;
use App\Mutu\KonteksRapor;
use App\Mutu\RaporPondok;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/*
| Dasbor dengan data demo penuh (540 santri): tampil < 1 detik dari cache dan isinya sesuai peran (SPEC §8.1, §17).
| Satu tes agar DemoSeeder (± 4 menit) hanya dijalankan sekali.
*/

it('DemoSeeder Fase 9 mengisi data mutu; dasbor tampil < 1 detik dari cache dengan isi sesuai peran', function () {
    Storage::fake('public'); // DemoPublikSeeder menyalin foto galeri & berkas SPMB (Fase 10)
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class);

    expect(Santri::query()->withoutGlobalScopes()->count())->toBe(581) // + 1 hasil daftar ulang SPMB (DemoPublikSeeder) + 36 santri dua rombel (DemoKurikulumSeeder) + 4 lulusan (Demo12d2Seeder)
        ->and(SupervisiInstrumen::query()->count())->toBe(1)
        ->and(Supervisi::query()->where('status', 'selesai')->count())->toBe(6)
        ->and(Supervisi::query()->where('status', 'terjadwal')->count())->toBe(2)
        ->and(AdministrasiUstadz::query()->where('status', 'diverifikasi')->count())->toBeGreaterThan(10)
        ->and(RktProgram::query()->count())->toBe(7)
        ->and(Sop::query()->where('status', 'berlaku')->count())->toBe(6) // 3 unit TMI (DemoMutuSeeder) + 3 pondok (Demo12gSeeder)
        ->and(DokumenResmi::query()->count())->toBe(6)
        ->and(TracerRespon::query()->count())->toBeGreaterThanOrEqual(10)
        ->and(RaporPondokSnapshot::query()->count())->toBe(1);

    // Kedelapan bidang memenuhi syarat data minimum → skor total tersedia.
    $rapor = app(RaporPondok::class)->hasil(KonteksRapor::untuk(null));
    expect($rapor->bidangCukup)->toBe(8)->and($rapor->skor)->not->toBeNull();

    // Admin: permintaan pertama menghangatkan cache, permintaan kedua dari cache < 1 detik.
    $admin = User::query()->where('email', (string) config('nuqth.demo.admin_email'))->sole();
    masukSebagai($admin);
    $this->get('/admin')->assertOk();
    expect(Cache::has('dasbor:'.$admin->id.':'.today()->toDateString()))->toBeTrue();

    app()->forgetScopedInstances();
    $mulai = microtime(true);
    $this->get('/admin')->assertOk()
        ->assertSee('Yang Perlu Anda Kerjakan')
        ->assertSee('Skor Kesehatan Pondok')
        ->assertSee('Kehadiran 14 hari terakhir')
        ->assertSee('Bukti transfer'); // antrean demo: 2 bukti transfer menunggu
    expect(microtime(true) - $mulai)->toBeLessThan(1.0);

    $this->get(RaporPondokPage::getUrl())->assertOk()->assertSee('Penyerapan lulusan');

    // Konten per peran.
    $peran = [
        'ustadz@nuqth.test' => ['lihat' => 'Mengajar hari ini', 'tidak' => 'Skor Kesehatan Pondok'],
        'wali-kelas@nuqth.test' => ['lihat' => 'Kelas perwalian', 'tidak' => 'Keuangan hari ini'],
        'musyrif@nuqth.test' => ['lihat' => 'Kamar binaan', 'tidak' => 'Keuangan hari ini'],
        'bendahara@nuqth.test' => ['lihat' => 'Keuangan hari ini', 'tidak' => 'Mengajar hari ini'],
    ];

    foreach ($peran as $email => $harap) {
        // Sesi baru per pengguna: AuthenticateSession Filament menolak sesi yang masih membawa hash sandi pengguna sebelumnya.
        app()->forgetScopedInstances();
        $this->flushSession();
        app('auth')->forgetGuards();
        masukSebagai(User::query()->where('email', $email)->sole());
        $res = $this->get('/admin');
        expect($res->status())->toBe(200, $email.' → '.$res->headers->get('Location'));
        $res->assertSee($harap['lihat'])->assertDontSee($harap['tidak']);
    }

    // Antrean kerja admin dihitung dari demo dan ringkasannya tidak hijau (ada pekerjaan).
    $hasil = app(PenandaKerja::class)->untukPengguna($admin);
    expect(collect($hasil)->sum('jumlah'))->toBeGreaterThan(0)
        ->and(PenandaKerja::lampuRingkas($hasil)->value)->not->toBe('hijau');
});
