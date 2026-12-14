<?php

use App\Actions\Absensi\AjukanIzinSantri;
use App\Actions\Absensi\CatatAbsensiHarian;
use App\Actions\Absensi\IsiJurnalMengajar;
use App\Actions\Absensi\PutuskanIzinSantri;
use App\Agent\Actor;
use App\Filament\Pages\AbsenKelas;
use App\Filament\Pages\AbsenSaya;
use App\Filament\Pages\AbsensiPegawaiPage;
use App\Filament\Pages\KelasKosongPengganti;
use App\Filament\Pages\LaporanKehadiranPage;
use App\Filament\Pages\PengaturanPondok;
use App\Filament\Resources\IzinSantri\Pages\ListIzinSantri;
use App\Filament\Resources\JurnalMengajar\Pages\ListJurnalMengajar;
use App\Models\AbsensiHarian;
use App\Models\AbsensiPegawai;
use App\Models\AbsensiSesi;
use App\Models\AuditLog;
use App\Models\IzinSantri;
use App\Models\JurnalMengajar;
use App\Models\KalenderEvent;
use App\Models\PenugasanPengganti;
use App\Models\User;
use Livewire\Livewire;

beforeEach(fn () => hariUji());

const HALAMAN_KEHADIRAN = [
    'absen' => '/admin/absen',
    'izin' => '/admin/izin-santri',
    'izin.tambah' => '/admin/izin-santri/tambah',
    'jurnal' => '/admin/jurnal-mengajar',
    'piket' => '/admin/jadwal-piket',
    'piket.tambah' => '/admin/jadwal-piket/tambah',
    'keamanan' => '/admin/keamanan-kelas',
    'keamanan.tambah' => '/admin/keamanan-kelas/tambah',
    'kosong' => '/admin/kelas-kosong',
    'laporan' => '/admin/laporan-kehadiran',
    'bolos' => '/admin/rekap-bolos',
    'pegawai' => '/admin/absensi-pegawai',
];

dataset('peran_kehadiran', [
    'admin_unit' => ['admin_unit', array_keys(HALAMAN_KEHADIRAN)],
    'mudir' => ['mudir', ['izin', 'jurnal', 'piket', 'keamanan', 'kosong', 'laporan', 'bolos', 'pegawai']],
    'wakil_kurikulum' => ['wakil_kurikulum', ['jurnal', 'piket', 'piket.tambah', 'keamanan', 'kosong', 'laporan', 'bolos', 'pegawai']],
    'wakil_kesiswaan' => ['wakil_kesiswaan', ['izin', 'izin.tambah', 'piket', 'keamanan', 'keamanan.tambah', 'kosong', 'laporan', 'bolos']],
    'ustadz' => ['ustadz', ['absen', 'jurnal', 'piket', 'keamanan', 'keamanan.tambah', 'laporan', 'bolos']],
    'wali_kelas' => ['wali_kelas', ['absen', 'izin', 'izin.tambah', 'jurnal', 'piket', 'keamanan', 'keamanan.tambah', 'laporan', 'bolos']],
    'musyrif' => ['musyrif', ['izin', 'izin.tambah', 'laporan', 'bolos']],
    'konselor' => ['konselor', ['keamanan', 'laporan', 'bolos']],
    'petugas_uks' => ['petugas_uks', ['izin', 'izin.tambah']],
    'santri' => ['santri', []],
]);

it('membuka hanya halaman kehadiran yang diizinkan untuk peran', function (string $peran, array $boleh) {
    $this->actingAs(pengguna($peran, [unit()], ['app_authentication_secret' => 'JBSWY3DPEHPK3PXP']));

    foreach (HALAMAN_KEHADIRAN as $kunci => $url) {
        $harapan = in_array($kunci, $boleh, true) ? 200 : 403;
        expect($this->get($url)->status())->toBe($harapan, "Peran {$peran} membuka {$url}");
    }
})->with('peran_kehadiran');

function masukSebagai(User $user): User
{
    $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    test()->actingAs($user);

    return $user;
}

it('beranda Absen Saya menampilkan sesi ustadz hari ini dan statusnya', function () {
    $k = kelasAbsen(2);
    masukSebagai($k['ustadz']->user);

    Livewire::test(AbsenSaya::class)
        ->assertSee($k['jadwal']->mapelKelas->mapel->nama)
        ->assertSee('Belum diabsen')
        ->assertSee(AbsenKelas::getUrl(['jadwal' => $k['jadwal']->id]), escape: false);
});

it('ustadz menyimpan absen 32 santri dan jurnal dalam satu ketukan Simpan', function () {
    $k = kelasAbsen(32);
    masukSebagai($k['ustadz']->user);
    $status = collect($k['santri'])->mapWithKeys(fn ($s) => [$s->id => 'hadir'])->all();
    $status[$k['santri'][4]->id] = 'alpa';
    $status[$k['santri'][9]->id] = 'sakit';

    Livewire::withQueryParams(['jadwal' => $k['jadwal']->id])
        ->test(AbsenKelas::class)
        ->assertSee($k['santri'][0]->nama)
        ->set('materi', 'Bab 4: Shalat')
        ->call('simpan', $status, [$k['santri'][9]->id => 'Demam'], [$k['santri'][0]->id => 'qr'])
        ->assertHasNoErrors()
        ->assertRedirect(AbsenSaya::getUrl());

    expect(AbsensiSesi::query()->withoutGlobalScopes()->count())->toBe(32)
        ->and(AbsensiSesi::query()->withoutGlobalScopes()->where('santri_id', $k['santri'][9]->id)->value('keterangan'))->toBe('Demam')
        ->and(AbsensiSesi::query()->withoutGlobalScopes()->where('santri_id', $k['santri'][0]->id)->value('metode')->value)->toBe('qr')
        ->and(JurnalMengajar::query()->withoutGlobalScopes()->sole()->materi)->toBe('Bab 4: Shalat')
        ->and(AuditLog::query()->whereIn('action', ['absensi.catat_absensi_sesi', 'absensi.isi_jurnal_mengajar'])->count())->toBe(2);
});

it('layar absen mengisi izin berjalan otomatis dan pindai kartu menemukan santri kelas', function () {
    $k = kelasAbsen(2);
    [$a, $b] = $k['santri'];
    $id = (int) jalankan(AjukanIzinSantri::class, Actor::system(), ['santri_id' => $b->id, 'jenis' => 'sakit', 'keperluan' => 'Demam tinggi', 'mulai' => '2026-12-13 20:00', 'rencana_kembali' => '2026-12-15 08:00'])->data['id'];
    jalankan(PutuskanIzinSantri::class, Actor::system(), ['izin_id' => $id, 'keputusan' => 'setujui']);
    masukSebagai($k['ustadz']->user);

    $halaman = Livewire::withQueryParams(['jadwal' => $k['jadwal']->id])->test(AbsenKelas::class)
        ->assertViewHas('status', fn (array $s): bool => $s[$a->id] === 'hadir' && $s[$b->id] === 'sakit')
        ->assertSee('Izin sakit s.d.');

    expect($halaman->instance()->cariKartu($a->isiQr()))->toBe(['id' => $a->id, 'nama' => $a->nama])
        ->and($halaman->instance()->cariKartu(santriUji($k['unit'])->isiQr()))->toBeNull();

    $halaman->call('simpan', [$a->id => 'hadir', $b->id => 'sakit']);
    expect(AbsensiSesi::query()->withoutGlobalScopes()->where('santri_id', $b->id)->value('izin_santri_id'))->toBe($id);
});

it('layar absen menolak ustadz lain, tanggal lampau tanpa izin koreksi, dan menampilkan hari libur', function () {
    $k = kelasAbsen(1);
    $lain = ustadzUji($k['unit'], 'Ust. Lain');

    masukSebagai($lain->user);
    $this->get(AbsenKelas::getUrl(['jadwal' => $k['jadwal']->id]))->assertForbidden();

    masukSebagai($k['ustadz']->user);
    $this->get(AbsenKelas::getUrl(['jadwal' => $k['jadwal']->id, 'tanggal' => '2026-12-07']))->assertForbidden();
    $this->get(AbsenKelas::getUrl(['jadwal' => $k['jadwal']->id]))->assertOk();

    KalenderEvent::query()->create(['judul' => 'Libur Haul', 'jenis' => 'libur', 'tanggal_mulai' => '2026-12-14', 'tanggal_selesai' => '2026-12-14']);
    $this->get(AbsenKelas::getUrl(['jadwal' => $k['jadwal']->id]))->assertOk()->assertSee('Libur Haul');
});

it('wakil kesiswaan mengoreksi absen harian lampau dengan alasan lewat layar absen', function () {
    $k = kelasAbsen(2);
    masukSebagai(pengguna('wakil_kesiswaan', [$k['unit']]));
    $status = [$k['santri'][0]->id => 'hadir', $k['santri'][1]->id => 'alpa'];

    $halaman = Livewire::withQueryParams(['kelas' => $k['kelas']->id, 'tanggal' => '2026-12-12'])->test(AbsenKelas::class)
        ->assertSet('koreksi', true)
        ->call('simpan', $status);

    expect(AbsensiHarian::query()->withoutGlobalScopes()->count())->toBe(0);
    $halaman->assertNotified();

    $halaman->set('alasan', 'Susulan dari buku piket')->call('simpan', $status);
    expect(AbsensiHarian::query()->withoutGlobalScopes()->whereDate('tanggal', '2026-12-12')->count())->toBe(2)
        ->and(AuditLog::query()->where('action', 'absensi.koreksi_absensi')->count())->toBe(1);
});

it('wakil kurikulum memverifikasi jurnal dari daftar dan menugaskan pengganti dari halaman kelas kosong', function () {
    $k = kelasAbsen(1);
    $bebas = ustadzUji($k['unit'], 'Ust. Bebas');
    jalankan(IsiJurnalMengajar::class, $k['ustadz']->user, ['jadwal_id' => $k['jadwal']->id, 'materi' => 'Materi uji']);
    $jurnal = JurnalMengajar::query()->withoutGlobalScopes()->sole();
    $kosong = kelasAbsen(1, $k['unit'], '7K', '07:45', '08:25');
    masukSebagai(pengguna('wakil_kurikulum', [$k['unit']]));

    Livewire::test(ListJurnalMengajar::class)
        ->assertCanSeeTableRecords([$jurnal])
        ->callTableAction('verifikasi', $jurnal, ['catatan' => 'Oke']);
    expect($jurnal->fresh()?->sudahDiverifikasi())->toBeTrue();

    Livewire::test(KelasKosongPengganti::class)
        ->assertSee('7K')
        ->callAction('pengganti', ['pegawai_pengganti_id' => $bebas->id, 'alasan' => 'Sakit'], ['jadwal' => $kosong['jadwal']->id]);
    expect(PenugasanPengganti::query()->withoutGlobalScopes()->sole()->pegawai_pengganti_id)->toBe($bebas->id);
});

it('wakil kesiswaan menyetujui izin dari daftar dan surat izin bisa dicetak', function () {
    $k = kelasAbsen(1);
    $id = (int) jalankan(AjukanIzinSantri::class, Actor::system(), ['santri_id' => $k['santri'][0]->id, 'jenis' => 'pulang', 'keperluan' => 'Acara keluarga', 'mulai' => '2026-12-14 13:00', 'rencana_kembali' => '2026-12-16 17:00'])->data['id'];
    $izin = IzinSantri::query()->withoutGlobalScopes()->findOrFail($id);
    masukSebagai(pengguna('wakil_kesiswaan', [$k['unit']]));

    Livewire::test(ListIzinSantri::class)->callTableAction('setujui', $izin);
    expect($izin->fresh()?->nomor)->not->toBeNull();

    $this->get(route('filament.admin.cetak.surat-izin', $izin))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(AuditLog::query()->where('action', 'dokumen.catat_cetak_dokumen')->latest('id')->first()?->after['jenis'])->toBe('surat_izin');
});

it('laporan kehadiran tampil dan bisa diunduh Excel & PDF', function () {
    $k = kelasAbsen(2);
    jalankan(CatatAbsensiHarian::class, Actor::system(), ['kelas_id' => $k['kelas']->id, 'entri' => entriAbsen($k['santri'], [$k['santri'][1]->id => 'alpa'])]);
    masukSebagai(pengguna('wakil_kesiswaan', [$k['unit']]));

    Livewire::withQueryParams(['kelas' => $k['kelas']->id, 'dari' => '2026-12-14', 'sampai' => '2026-12-14'])->test(LaporanKehadiranPage::class)
        ->assertSee($k['santri'][1]->nama)->assertSee('0,0%')->assertSee('100,0%');

    $param = ['kelas' => $k['kelas']->id, 'dari' => '2026-12-01', 'sampai' => '2026-12-14'];
    $this->get(route('filament.admin.laporan.kehadiran', ['format' => 'xlsx', ...$param]))->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    $this->get(route('filament.admin.laporan.kehadiran', ['format' => 'pdf', ...$param]))->assertOk()->assertHeader('Content-Type', 'application/pdf');

    masukSebagai(pengguna('petugas_uks', [$k['unit']]));
    $this->get(route('filament.admin.laporan.kehadiran', ['format' => 'pdf', ...$param]))->assertForbidden();
});

it('admin unit mencatat absensi pegawai dari kisi harian', function () {
    $smp = unit('SMP', 'smp');
    $a = ustadzUji($smp, 'Ust. Kisi');
    masukSebagai(pengguna('admin_unit', [$smp]));

    Livewire::test(AbsensiPegawaiPage::class)
        ->assertSee('Ust. Kisi')
        ->call('semuaHadir')
        ->set("baris.{$a->id}.jam_masuk", '06:50')
        ->call('simpan')
        ->assertNotified();

    expect(AbsensiPegawai::query()->withoutGlobalScopes()->where('pegawai_id', $a->id)->value('status')->value)->toBe('hadir');
});

it('pengaturan kehadiran tersimpan lewat halaman Pengaturan Pondok', function () {
    masukSebagai(admin());

    Livewire::test(PengaturanPondok::class)
        ->set('data.absensi.hari_sekolah', ['6', '7', '1', '2', '3'])
        ->set('data.absensi.ambang_alpa_30_hari', 5)
        ->call('save')
        ->assertHasNoErrors();

    expect(pengaturan('absensi.hari_sekolah'))->toBe([1, 2, 3, 6, 7])
        ->and(pengaturan('absensi.ambang_alpa_30_hari'))->toBe(5);
});
