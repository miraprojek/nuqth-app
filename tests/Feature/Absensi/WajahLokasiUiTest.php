<?php

use App\Actions\Absensi\AbsenWajahMandiri;
use App\Actions\Akademik\BuatAgendaKalender;
use App\Agent\Actor;
use App\Filament\Pages\AbsenSaya;
use App\Filament\Pages\AbsenWajahSaya;
use App\Filament\Pages\DaftarWajah;
use App\Filament\Pages\KedatanganSantriPage;
use App\Filament\Pages\PengaturanPondok;
use App\Filament\Pages\PersetujuanDataWali;
use App\Filament\Resources\AbsensiWajah\AbsensiWajahResource;
use App\Filament\Resources\AbsensiWajah\Pages\ListAbsensiWajah;
use App\Filament\Resources\KartuRfid\Pages\ListKartuRfid;
use App\Filament\Resources\PerangkatAbsen\Pages\ListPerangkatAbsen;
use App\Filament\Resources\TempelRfid\Pages\ListTempelRfid;
use App\Models\AbsensiPegawai;
use App\Models\AbsensiWajah;
use App\Models\FaceEmbedding;
use App\Models\KartuRfid;
use App\Models\KedatanganSantri;
use App\Models\PerangkatAbsen;
use App\Models\PersetujuanData;
use App\Support\Wajah\FotoBukti;
use Database\Seeders\DemoWajahLokasiSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    hariUji();
    Storage::fake(FotoBukti::DISK);
});

const HALAMAN_3B = [
    'lokasi' => '/admin/absen-lokasi',
    'perangkat' => '/admin/perangkat-absen',
    'kartu' => '/admin/kartu-rfid',
    'tempel' => '/admin/riwayat-tempel',
    'kedatangan' => '/admin/kedatangan',
    'persetujuan' => '/admin/persetujuan-data',
];

dataset('peran_3b', [
    'admin_unit' => ['admin_unit', array_keys(HALAMAN_3B)],
    'mudir' => ['mudir', array_keys(HALAMAN_3B)], // *.view: melihat semua, hanya memutuskan absen lokasi
    'wakil_kesiswaan' => ['wakil_kesiswaan', ['kartu', 'tempel', 'kedatangan', 'persetujuan']],
    'musyrif' => ['musyrif', ['kartu', 'tempel', 'kedatangan', 'persetujuan']],
    'ustadz' => ['ustadz', []],
    'bendahara' => ['bendahara', []],
    'santri' => ['santri', []],
]);

it('membuka hanya halaman wajah/lokasi/perangkat yang diizinkan untuk peran', function (string $peran, array $boleh) {
    $this->actingAs(pengguna($peran, [unit()], ['app_authentication_secret' => 'JBSWY3DPEHPK3PXP']));

    foreach (HALAMAN_3B as $kunci => $url) {
        $harapan = in_array($kunci, $boleh, true) ? 200 : 403;
        expect($this->get($url)->status())->toBe($harapan, "Peran {$peran} membuka {$url}");
    }

    // Absen wajah mandiri butuh data pegawai; akun tanpa pegawai tidak bisa membuka.
    expect($this->get('/admin/absen/wajah')->status())->toBe(403);
})->with('peran_3b');

it('pegawai membuka layar absen wajah dari Absen Saya dan mengirim absen lewat Livewire', function () {
    aturGeofence();
    $unit = unit();
    $pegawai = ustadzUji($unit);
    $v = daftarkanWajahUji($pegawai, 41);
    masukSebagai($pegawai->user);

    Livewire::test(AbsenSaya::class)->assertSee('Absen masuk/pulang');
    $this->get('/admin/absen/wajah')->assertOk()->assertSee('Absen masuk')->assertSee('wajah.js', false);

    $hasil = Livewire::test(AbsenWajahSaya::class)->instance()->kirim(geserVektor($v), LAT_PONDOK, LNG_PONDOK, 10.0);
    expect($hasil)->toMatchArray(['ok' => true, 'perluBukti' => false])
        ->and(AbsensiPegawai::query()->withoutGlobalScopes()->where('pegawai_id', $pegawai->id)->sole()->metode->value)->toBe('wajah');

    hariUji('2026-12-14 15:00:00');
    $luar = Livewire::test(AbsenWajahSaya::class)->instance()->kirim(geserVektor($v), -7.95, 111.55, 10.0);
    expect($luar)->toMatchArray(['ok' => false, 'perluBukti' => true]);

    $kirim = Livewire::test(AbsenWajahSaya::class)->instance()->kirim(geserVektor($v), -7.95, 111.55, 10.0, false, DemoWajahLokasiSeeder::FOTO, 'Ke dinas');
    expect($kirim)->toMatchArray(['ok' => true, 'menunggu' => true]);
});

it('layar absen wajah memberi tahu bila wajah belum didaftarkan', function () {
    $pegawai = ustadzUji(unit());
    masukSebagai($pegawai->user);

    Livewire::test(AbsenWajahSaya::class)->assertSee('Wajah Anda belum didaftarkan');
});

it('menyimpan geofence dan ambang dari Pengaturan Pondok', function () {
    masukSebagai(admin());

    Livewire::test(PengaturanPondok::class)
        ->set('data.absensi.geofence', [['nama' => 'Kompleks', 'lat' => '-7.8687', 'lng' => '111.4621', 'radius_m' => '250']])
        ->set('data.absensi.wajah_ambang', '0.45')
        ->set('data.absensi.jam_batas_kedatangan', '16:30')
        ->call('save')
        ->assertHasNoErrors();

    expect(pengaturan('absensi.geofence'))->toEqual([['nama' => 'Kompleks', 'lat' => -7.8687, 'lng' => 111.4621, 'radius_m' => 250]])
        ->and(pengaturan('absensi.wajah_ambang'))->toBe(0.45)
        ->and(pengaturan('absensi.jam_batas_kedatangan'))->toBe('16:30');
});

it('antrean absen lokasi: mudir menyetujui dan menolak dari tabel', function () {
    aturGeofence();
    $unit = unit();
    $p1 = ustadzUji($unit, 'Ust. Satu');
    $p2 = ustadzUji($unit, 'Ust. Dua');
    $v1 = daftarkanWajahUji($p1, 51);
    $v2 = daftarkanWajahUji($p2, 52);
    $bukti = ['lat' => -7.95, 'lng' => 111.55, 'akurasi' => 10, 'foto' => DemoWajahLokasiSeeder::FOTO, 'keterangan' => 'Tugas luar'];
    $a1 = AbsensiWajah::query()->findOrFail(jalankan(AbsenWajahMandiri::class, $p1->user, ['embedding' => $v1, ...$bukti])->data['id']);
    $a2 = AbsensiWajah::query()->findOrFail(jalankan(AbsenWajahMandiri::class, $p2->user, ['embedding' => $v2, ...$bukti])->data['id']);

    masukSebagai(pengguna('mudir', [$unit]));

    expect(AbsensiWajahResource::getNavigationBadge())->toBe('2')
        ->and(AbsensiWajahResource::urlFoto($a1))->toContain('signature=');

    Livewire::test(ListAbsensiWajah::class)
        ->assertCanSeeTableRecords([$a1, $a2])
        ->callTableAction('setujui', $a1)
        ->callTableAction('tolak', $a2, ['alasan' => 'Tidak ada surat tugas'])
        ->assertHasNoTableActionErrors();

    expect($a1->fresh()?->status_persetujuan->value)->toBe('disetujui')
        ->and($a2->fresh()?->status_persetujuan->value)->toBe('ditolak')
        ->and(AbsensiPegawai::query()->withoutGlobalScopes()->where('pegawai_id', $p1->id)->sole()->status->value)->toBe('dinas_luar');

    // foto bukti hanya lewat URL bertanda tangan
    $this->get('/admin/absensi-lokasi/'.$a1->id.'/foto')->assertForbidden();
    $this->get(AbsensiWajahResource::urlFoto($a1))->assertOk();
});

it('perangkat baru menampilkan token sekali lalu menghapusnya dari state saat modal ditutup', function () {
    masukSebagai(admin());

    $halaman = Livewire::test(ListPerangkatAbsen::class)
        ->callAction('tambah', ['nama' => 'Pembaca kantor', 'jenis' => 'pembaca_rfid', 'mode' => 'pegawai'])
        ->assertActionMounted('rahasia');

    $token = (string) $halaman->get('rahasia.token');
    $perangkat = PerangkatAbsen::query()->withoutGlobalScopes()->sole();

    expect($token)->toStartWith('nqp_')
        ->and($perangkat->token_hash)->toBe(PerangkatAbsen::hashToken($token))
        ->and($perangkat->token_hash)->not->toBe($token);

    $halaman->call('unmountAction')->assertSet('rahasia', []);

    $kiosk = Livewire::test(ListPerangkatAbsen::class)
        ->callAction('tambah', ['nama' => 'Kiosk gerbang', 'jenis' => 'kiosk', 'mode' => 'kedatangan']);
    expect((string) $kiosk->get('rahasia.url_aktivasi'))->toContain('/kiosk/aktivasi/');
});

it('mendaftarkan kartu RFID dari halaman kartu dan menampilkan riwayat tempel', function () {
    $unit = unit();
    $santri = santriUji($unit);
    masukSebagai(pengguna('admin_unit', [$unit]));

    Livewire::test(ListKartuRfid::class)
        ->callAction('daftar', ['uid' => '04 a1 b2 c3', 'pemilik_type' => 'santri', 'pemilik_id' => $santri->id])
        ->assertHasNoActionErrors();

    expect(KartuRfid::query()->sole()->uid)->toBe('04A1B2C3');

    Livewire::test(ListTempelRfid::class)->assertSuccessful();
});

it('halaman kedatangan menghitung belum/terlambat dan petugas mencatat kedatangan manual', function () {
    $unit = unit();
    $s1 = santriUji($unit, null, ['nama' => 'Ahmad Datang']);
    $s2 = santriUji($unit, null, ['nama' => 'Budi Belum']);
    jalankan(BuatAgendaKalender::class, Actor::system(), ['judul' => 'Libur semester', 'jenis' => 'libur', 'tanggal_mulai' => '2026-12-05', 'tanggal_selesai' => '2026-12-14']);
    masukSebagai(pengguna('musyrif', [$unit]));

    Livewire::test(KedatanganSantriPage::class)
        ->assertSee('Libur semester')
        ->assertSee('Ahmad Datang')
        ->call('catat', $s1->id)
        ->assertDontSee('Ahmad Datang')
        ->assertSee('Budi Belum')
        ->set('tampil', 'datang')
        ->assertSee('Ahmad Datang');

    expect(KedatanganSantri::query()->withoutGlobalScopes()->where('santri_id', $s1->id)->sole()->terlambat)->toBeFalse();
});

it('mencatat persetujuan wali dari tabel lalu mendaftarkan wajah di halaman Daftar Wajah', function () {
    $unit = unit();
    $santri = santriUji($unit);
    masukSebagai(pengguna('admin_unit', [$unit]));

    // belum ada persetujuan → halaman daftar wajah menolak menampilkan kamera
    Livewire::withQueryParams(['jenis' => 'santri', 'id' => $santri->id])->test(DaftarWajah::class)
        ->assertSee('Belum ada persetujuan');

    Livewire::test(PersetujuanDataWali::class)
        ->assertCanSeeTableRecords([$santri])
        ->callTableAction('catat', $santri, ['jenis' => 'wajah', 'status' => 'diberikan', 'cara' => 'formulir_kertas'])
        ->assertHasNoTableActionErrors();

    expect(PersetujuanData::query()->where('santri_id', $santri->id)->sole()->status->value)->toBe('diberikan');

    $v = vektorWajah(61);
    $hasil = Livewire::withQueryParams(['jenis' => 'santri', 'id' => $santri->id])->test(DaftarWajah::class)
        ->assertDontSee('Belum ada persetujuan')
        ->instance()->simpan([$v, geserVektor($v), geserVektor($v, 0.02, 8)]);

    expect($hasil['ok'])->toBeTrue()
        ->and(FaceEmbedding::query()->where('person_id', $santri->id)->count())->toBe(3);

    Livewire::test(PersetujuanDataWali::class)->callTableAction('hapusWajah', $santri);
    expect(FaceEmbedding::query()->count())->toBe(0);
});

it('admin unit tidak bisa membuka pendaftaran wajah santri unit lain', function () {
    $santri = santriUji(unit('MA', 'ma'));
    masukSebagai(pengguna('admin_unit', [unit()]));

    $this->get('/admin/daftar-wajah?jenis=santri&id='.$santri->id)->assertNotFound();
});
