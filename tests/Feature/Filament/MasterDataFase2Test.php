<?php

use App\Filament\Pages\JadwalKelas;
use App\Filament\Pages\KenaikanKelas;
use App\Filament\Pages\PusatImpor;
use App\Filament\Resources\Jadwal\Pages\CreateJadwal;
use App\Filament\Resources\Santri\Pages\CreateSantri;
use App\Filament\Resources\Santri\Pages\EditSantri;
use App\Filament\Resources\Santri\Pages\ListSantri;
use App\Models\AuditLog;
use App\Models\Jadwal;
use App\Models\Santri;
use App\Models\Wali;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

/*
| Matriks akses halaman Fase 2 per peran (kunci → URL). Daftar per peran = halaman yang BOLEH dibuka.
*/

const HALAMAN_FASE_2 = [
    'santri' => '/admin/santri',
    'santri.tambah' => '/admin/santri/tambah',
    'wali' => '/admin/wali',
    'pegawai' => '/admin/pegawai',
    'pegawai.tambah' => '/admin/pegawai/tambah',
    'kelas' => '/admin/kelas',
    'kelas.tambah' => '/admin/kelas/tambah',
    'mapel' => '/admin/mapel',
    'jam' => '/admin/jam-pelajaran',
    'ruang' => '/admin/ruang',
    'jadwal' => '/admin/jadwal',
    'jadwal.tambah' => '/admin/jadwal/tambah',
    'jadwal_kelas' => '/admin/jadwal-kelas',
    'impor' => '/admin/pusat-impor',
    'kenaikan' => '/admin/kenaikan-kelas',
];

dataset('peran_fase_2', [
    'super_admin' => ['super_admin', array_keys(HALAMAN_FASE_2)],
    'admin_unit' => ['admin_unit', array_keys(HALAMAN_FASE_2)],
    'mudir' => ['mudir', ['santri', 'wali', 'pegawai', 'kelas', 'mapel', 'jam', 'ruang', 'jadwal', 'jadwal_kelas', 'impor']],
    'wakil_kurikulum' => ['wakil_kurikulum', ['santri', 'pegawai', 'kelas', 'kelas.tambah', 'mapel', 'jam', 'ruang', 'jadwal', 'jadwal.tambah', 'jadwal_kelas', 'kenaikan']],
    'wakil_kesiswaan' => ['wakil_kesiswaan', ['santri', 'wali', 'kelas']],
    'wakil_sarpras' => ['wakil_sarpras', ['ruang']],
    'ustadz' => ['ustadz', ['santri', 'kelas', 'mapel', 'jam', 'jadwal', 'jadwal_kelas']],
    'wali_kelas' => ['wali_kelas', ['santri', 'kelas', 'mapel', 'jam', 'jadwal', 'jadwal_kelas']],
    'bendahara' => ['bendahara', ['santri', 'wali', 'pegawai']],
    'kasir_koperasi' => ['kasir_koperasi', []],
    'santri' => ['santri', []],
]);

it('membuka hanya halaman Fase 2 yang diizinkan untuk peran', function (string $peran, array $boleh) {
    $user = pengguna($peran, [unit()], ['app_authentication_secret' => 'JBSWY3DPEHPK3PXP']);
    $this->actingAs($user);

    foreach (HALAMAN_FASE_2 as $kunci => $url) {
        $harapan = in_array($kunci, $boleh, true) ? 200 : 403;

        expect($this->get($url)->status())->toBe($harapan, "Peran {$peran} membuka {$url}");
    }
})->with('peran_fase_2');

it('membuka halaman detail, ubah, dan kelas berisi data tanpa galat', function () {
    $unit = unit();
    $kelas = kelasUji($unit);
    $santri = santriUji($unit, $kelas);
    $this->actingAs(admin());

    $this->get("/admin/santri/{$santri->id}")->assertOk()->assertSee($santri->nama);
    $this->get("/admin/santri/{$santri->id}/ubah")->assertOk();
    $this->get("/admin/kelas/{$kelas->id}/ubah")->assertOk();
    $this->get('/admin/jadwal-kelas?kelas='.$kelas->id)->assertOk();
});

it('membuat santri lewat panel; NIK hanya tampil bagi pemegang izin', function () {
    $unit = unit();
    $this->actingAs(admin());

    Livewire::test(CreateSantri::class)
        ->fillForm(['unit_id' => $unit->id, 'nis' => '777', 'nama' => 'Santri Panel', 'jk' => 'L', 'nik' => '3273012345678901'])
        ->call('create')
        ->assertHasNoFormErrors();

    $santri = Santri::query()->where('nis', '777')->sole();
    expect($santri->nik)->toBe('3273012345678901')
        ->and(AuditLog::query()->where('action', 'santri.buat_santri')->where('channel', 'web')->exists())->toBeTrue();

    $this->actingAs(pengguna('wakil_kesiswaan', [$unit], ['app_authentication_secret' => 'JBSWY3DPEHPK3PXP']));

    Livewire::test(EditSantri::class, ['record' => $santri->getRouteKey()])
        ->assertFormFieldDoesNotExist('nik')
        ->fillForm(['nama' => 'Santri Panel Diubah'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($santri->fresh()?->nama)->toBe('Santri Panel Diubah')
        ->and($santri->fresh()?->nik)->toBe('3273012345678901');
});

it('menampilkan NIK tersamar di daftar santri', function () {
    $unit = unit();
    $santri = santriUji($unit, attrs: ['nik' => '3273012345678901']);
    $this->actingAs(admin());

    Livewire::test(ListSantri::class)
        ->assertCanSeeTableRecords([$santri])
        ->assertDontSee('3273012345678901');
});

it('form jadwal menampilkan peringatan bentrok sebelum disimpan', function () {
    $unit = unit();
    $ustadz = ustadzUji($unit, 'Ust. Sibuk');
    $kelasA = kelasUji($unit, nama: '7A');
    $kelasB = kelasUji($unit, nama: '7B');
    $jam = jamUji($unit, 1, '07:00', '07:40');
    Jadwal::query()->create(['kelas_id' => $kelasA->id, 'mapel_kelas_id' => mapelKelasUji($kelasA, $ustadz)->id, 'hari' => 1, 'jam_pelajaran_id' => $jam->id]);
    $mkB = mapelKelasUji($kelasB, $ustadz);

    $this->actingAs(admin());

    Livewire::test(CreateJadwal::class)
        ->fillForm(['kelas_id' => $kelasB->id, 'mapel_kelas_id' => $mkB->id, 'hari' => 1, 'jam_pelajaran_id' => $jam->id])
        ->assertSee('sudah mengajar')
        ->call('create')
        ->assertHasFormErrors();

    expect(Jadwal::query()->count())->toBe(1);
});

it('Pusat Impor: unggah, periksa dulu, lalu simpan', function () {
    $unit = unit();
    $this->actingAs(admin());
    $csv = "NIS,Nama lengkap,L/P,Nama ayah,HP ayah\n9001,Santri CSV Satu,L,Ayah CSV,081299990000\n9002,Santri CSV Dua,P,Ayah CSV,081299990000\n";
    $berkas = UploadedFile::fake()->createWithContent('santri.csv', $csv);

    $halaman = Livewire::test(PusatImpor::class)
        ->fillForm(['jenis' => 'santri', 'unit_id' => $unit->id, 'berkas' => $berkas])
        ->call('periksa')
        ->assertHasNoFormErrors()
        ->assertSet('sudahDiperiksa', true)
        ->assertSee('Santri CSV Dua');

    expect(Santri::query()->count())->toBe(0);

    $halaman->call('simpan');

    expect(Santri::query()->count())->toBe(2)
        ->and(Wali::query()->count())->toBe(1);
});

it('halaman Kenaikan Kelas memberi pratinjau tanpa menyimpan lalu memproses', function () {
    $unit = unit();
    $ta1 = taAktif($unit, '2026/2027');
    $ta2 = taAktif($unit, '2027/2028', aktif: false);
    $asal = kelasUji($unit, $ta1, '7A', 7);
    $tujuan = kelasUji($unit, $ta2, '8A', 8);
    kelasUji($unit, $ta1, '9A', 9);
    $santri = santriUji($unit, $asal);

    $this->actingAs(admin());

    $halaman = Livewire::test(KenaikanKelas::class)
        ->set('kelasAsal', $asal->id)
        ->assertSet("items.{$santri->id}.kelas_tujuan_id", $tujuan->id)
        ->callAction('pratinjau')
        ->assertSet('galat', [])
        ->assertSee('Pratinjau');

    expect($santri->fresh()?->kelas_id)->toBe($asal->id);

    $halaman->callAction('proses');

    expect($santri->fresh()?->kelas_id)->toBe($tujuan->id);
});

it('halaman Jadwal per Kelas menampilkan kisi jadwal', function () {
    $unit = unit();
    $kelas = kelasUji($unit);
    $jam = jamUji($unit, 1, '07:00', '07:40');
    Jadwal::query()->create(['kelas_id' => $kelas->id, 'mapel_kelas_id' => mapelKelasUji($kelas, ustadzUji($unit, 'Ust. Kisi'))->id, 'hari' => 2, 'jam_pelajaran_id' => $jam->id]);

    $this->actingAs(admin());

    Livewire::test(JadwalKelas::class, ['kelas' => $kelas->id])
        ->assertSee('Mapel FIQ')
        ->assertSee('Ust. Kisi')
        ->assertSee('Selasa');
});
