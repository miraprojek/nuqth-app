<?php

use App\Actions\Komunikasi\Alumni\SimpanAlumni;
use App\Actions\Komunikasi\Alumni\SimpanInfoAlumni;
use App\Actions\Komunikasi\Bantuan\AjukanTiket;
use App\Actions\Komunikasi\Bantuan\SimpanArtikelKb;
use App\Actions\Komunikasi\BukuTamu\CatatTamu;
use App\Actions\Komunikasi\Evoting\BukaEvoting;
use App\Actions\Komunikasi\Evoting\SimpanEvoting;
use App\Actions\Komunikasi\Pengumuman\SimpanPengumuman;
use App\Actions\Komunikasi\Pengumuman\TerbitkanPengumuman;
use App\Actions\Komunikasi\Perpustakaan\PinjamBuku;
use App\Actions\Komunikasi\Perpustakaan\SimpanBuku;
use App\Actions\Komunikasi\Perpustakaan\TambahEksemplar;
use App\Actions\Komunikasi\Pesan\KirimPesan;
use App\Actions\Komunikasi\Pesan\LaporkanPesan;
use App\Actions\Komunikasi\Pesan\MulaiPercakapan;
use App\Actions\Komunikasi\Rapat\SimpanRapat;
use App\Actions\Komunikasi\Survei\SimpanSurvei;
use App\Actions\Komunikasi\Survei\UbahStatusSurvei;
use App\Actions\Sarpras\AjukanPeminjamanSarpras;
use App\Actions\Sarpras\Bel\AktifkanProfilBel;
use App\Actions\Sarpras\Bel\SimpanJadwalBel;
use App\Actions\Sarpras\Bel\SimpanProfilBel;
use App\Actions\Sarpras\Bel\SimpanSuaraBel;
use App\Actions\Sarpras\LaporKerusakan;
use App\Actions\Sarpras\SimpanInventaris;
use App\Actions\Sarpras\SimpanJadwalPemeliharaan;
use App\Actions\Sistem\SimpanPerangkatWa;
use App\Actions\Surat\BuatSuratKeluar;
use App\Actions\Surat\CatatSuratMasuk;
use App\Actions\Surat\SimpanTemplatSurat;
use App\Actions\Surat\TerbitkanSuratKeluar;
use App\Agent\ResultStatus;
use App\Filament\Pages\Pesan as HalamanPesan;
use App\Filament\Resources\Alumni\Pages\ManageAlumni;
use App\Filament\Resources\AlumniInfo\Pages\ManageAlumniInfo;
use App\Filament\Resources\BelProfil\Pages\ManageBelProfil;
use App\Filament\Resources\BelSuara\Pages\ManageBelSuara;
use App\Filament\Resources\BukuTamu\Pages\ManageBukuTamu;
use App\Filament\Resources\Evoting\Pages\ManageEvoting;
use App\Filament\Resources\Inventaris\Pages\ManageInventaris;
use App\Filament\Resources\KbArtikel\Pages\ManageKbArtikel;
use App\Filament\Resources\LaporanKerusakan\Pages\ManageLaporanKerusakan;
use App\Filament\Resources\NotifikasiJenis\Pages\ManageNotifikasiJenis;
use App\Filament\Resources\PemeliharaanJadwal\Pages\ManagePemeliharaanJadwal;
use App\Filament\Resources\Pengumuman\Pages\ManagePengumuman;
use App\Filament\Resources\PerpustakaanBuku\Pages\ManagePerpustakaanBuku;
use App\Filament\Resources\PerpustakaanPinjam\Pages\ManagePerpustakaanPinjam;
use App\Filament\Resources\Rapat\Pages\ManageRapat;
use App\Filament\Resources\SarprasPeminjaman\Pages\ManageSarprasPeminjaman;
use App\Filament\Resources\SuratKeluar\Pages\ManageSuratKeluar;
use App\Filament\Resources\SuratMasuk\Pages\ManageSuratMasuk;
use App\Filament\Resources\SuratTemplate\Pages\ManageSuratTemplate;
use App\Filament\Resources\Survei\Pages\ManageSurvei;
use App\Filament\Resources\Tiket\Pages\ManageTiket;
use App\Filament\Resources\WaDevice\Pages\ManageWaDevice;
use App\Models\BelProfil;
use App\Models\Evoting;
use App\Models\LaporanKerusakan;
use App\Models\NotifikasiJenis;
use App\Models\PemeliharaanJadwal;
use App\Models\PerpustakaanBuku;
use App\Models\PerpustakaanEksemplar;
use App\Models\PesanThread;
use App\Models\Rapat;
use App\Models\Ruang;
use App\Models\Survei;
use App\Models\Tiket;
use App\Models\User;
use App\Support\FeatureFlags;
use Database\Seeders\NotifikasiBawaanSeeder;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

/** Jalankan Action dan pastikan berhasil (data uji selalu dibuat lewat Action). */
function okLayanan(string $action, User $user, array $input): mixed
{
    $r = jalankan($action, $user, $input);
    expect($r->status)->toBe(ResultStatus::Ok, $action.': '.$r->message);

    return $r->data;
}

/** Satu set data Fase 8 yang mengisi setiap layar baru, agar kolom & aksi per baris ikut dirender. */
function dataLayananUi(): array
{
    hariUji('2026-12-14 09:00:00');
    coaUji();
    test()->seed(NotifikasiBawaanSeeder::class);
    $k = kelasAbsen(2, unit('TMI', 'tmi'));
    $unit = $k['unit'];
    $admin = admin();
    $guru = pengguna('ustadz', [$unit], ['name' => 'Ust. Hasan']);

    okLayanan(SimpanPerangkatWa::class, $admin, ['nama' => 'WA Broadcast', 'peran' => 'broadcast', 'driver' => 'log', 'urutan' => 1, 'batas_per_menit' => 20, 'aktif' => true]);
    $p = okLayanan(SimpanPengumuman::class, $admin, ['judul' => 'Libur akhir semester', 'isi' => 'Libur mulai 22 Desember.', 'target' => ['peran' => ['ustadz']], 'kanal' => ['inapp']]);
    okLayanan(TerbitkanPengumuman::class, $admin, ['pengumuman_id' => $p['id']]);
    okLayanan(AjukanTiket::class, $guru, ['kategori' => 'akun', 'judul' => 'Lupa kata sandi', 'isi' => 'Bagaimana cara mengganti kata sandi akun saya?']);
    okLayanan(SimpanArtikelKb::class, $admin, ['judul' => 'Mengganti kata sandi', 'kategori' => 'akun', 'isi' => 'Buka menu Profil lalu pilih Ganti kata sandi.']);
    okLayanan(CatatSuratMasuk::class, $admin, ['tanggal_terima' => '2026-12-14', 'pengirim' => 'Kemenag Kota', 'perihal' => 'Undangan rakor']);
    okLayanan(SimpanTemplatSurat::class, $admin, ['kode' => 'SKS', 'nama' => 'Keterangan santri', 'jenis' => 'keterangan_santri', 'isi' => 'Menerangkan bahwa {nama_santri} adalah santri aktif.']);
    $s = okLayanan(BuatSuratKeluar::class, $admin, ['kode' => 'UND', 'tanggal' => '2026-12-14', 'tujuan' => 'Wali santri', 'perihal' => 'Undangan rapat wali', 'isi' => 'Dengan hormat, kami mengundang Bapak/Ibu.']);
    okLayanan(TerbitkanSuratKeluar::class, $admin, ['surat_keluar_id' => $s['id']]);
    okLayanan(SimpanRapat::class, $admin, ['judul' => 'Rapat evaluasi semester', 'mulai' => '2026-12-15 13:00:00', 'tempat' => 'Aula', 'peserta' => [$guru->id, $admin->id]]);
    $sv = okLayanan(SimpanSurvei::class, $admin, ['judul' => 'Kepuasan layanan', 'target_peran' => ['ustadz'], 'anonim' => true, 'pertanyaan' => [
        ['teks' => 'Seberapa puas Anda?', 'jenis' => 'skala', 'wajib' => true],
        ['teks' => 'Layanan terbaik', 'jenis' => 'pilihan', 'opsi' => ['Perpustakaan', 'Kantin'], 'wajib' => true],
    ]]);
    okLayanan(UbahStatusSurvei::class, $admin, ['survei_id' => $sv['id'], 'aksi' => 'buka']);
    $ev = okLayanan(SimpanEvoting::class, $admin, ['judul' => 'Ketua OSIS', 'pemilih_kelas_ids' => [$k['kelas']->id], 'kandidat' => [['nama' => 'Ali'], ['nama' => 'Umar']]]);
    okLayanan(BukaEvoting::class, $admin, ['evoting_id' => $ev['id']]);
    okLayanan(CatatTamu::class, $admin, ['nama' => 'Pak Budi', 'keperluan' => 'Menjenguk anak', 'jumlah_orang' => 2]);

    $buku = okLayanan(SimpanBuku::class, $admin, ['judul' => 'Fathul Qarib', 'pengarang' => 'Ibnu Qasim']);
    okLayanan(TambahEksemplar::class, $admin, ['perpustakaan_buku_id' => $buku['id'], 'jumlah' => 2]);
    $barcode = PerpustakaanEksemplar::query()->where('perpustakaan_buku_id', $buku['id'])->orderBy('id')->value('barcode');
    okLayanan(PinjamBuku::class, $admin, ['barcode' => $barcode, 'santri_id' => $k['santri'][0]->id, 'tanggal' => '2026-12-01']);

    $ruang = Ruang::query()->create(['unit_id' => $unit->id, 'kode' => 'R101', 'nama' => 'Kelas 7A', 'jenis' => 'kelas']);
    $inv = okLayanan(SimpanInventaris::class, $admin, ['kode' => 'INV-001', 'nama' => 'Proyektor', 'jumlah' => 1, 'kondisi' => 'baik', 'ruang_id' => $ruang->id, 'bisa_dipinjam' => true]);
    okLayanan(LaporKerusakan::class, $admin, ['ruang_id' => $ruang->id, 'mode' => 'biasa', 'pelapor_nama' => 'Admin', 'judul' => 'Lampu mati', 'uraian' => 'Lampu kelas mati total.']);
    okLayanan(AjukanPeminjamanSarpras::class, $guru, ['inventaris_id' => $inv['id'], 'mulai' => '2026-12-15 08:00:00', 'selesai' => '2026-12-15 10:00:00', 'keperluan' => 'Presentasi']);
    okLayanan(SimpanJadwalPemeliharaan::class, $admin, ['nama' => 'Servis AC', 'interval_hari' => 90, 'berikutnya' => '2026-12-10', 'ruang_id' => $ruang->id, 'pj_user_id' => $admin->id]);

    okLayanan(SimpanSuaraBel::class, $admin, ['nama' => 'Masuk kelas (TTS)', 'jenis' => 'tts', 'teks_tts' => 'Waktunya masuk kelas']);
    $bel = okLayanan(SimpanProfilBel::class, $admin, ['nama' => 'Reguler', 'jenis' => 'reguler']);
    okLayanan(AktifkanProfilBel::class, $admin, ['bel_profil_id' => $bel['id']]);
    okLayanan(SimpanJadwalBel::class, $admin, ['bel_profil_id' => $bel['id'], 'hari' => [1, 2], 'baris' => [['jam' => '07:00', 'label' => 'Masuk'], ['jam' => '12:00', 'label' => 'Istirahat']]]);

    okLayanan(SimpanAlumni::class, $admin, ['nama' => 'Fulan bin Fulan', 'angkatan' => 2024, 'kota' => 'Bogor', 'kegiatan' => 'kuliah', 'tampil_direktori' => true]);
    okLayanan(SimpanInfoAlumni::class, $admin, ['jenis' => 'beasiswa', 'judul' => 'Beasiswa Timur Tengah', 'isi' => 'Pendaftaran dibuka.', 'terbit' => true]);

    $t = okLayanan(MulaiPercakapan::class, $admin, ['user_id' => $guru->id]);
    $m = okLayanan(KirimPesan::class, $guru, ['pesan_thread_id' => $t['id'], 'isi' => 'Assalamu\'alaikum, rapat jadi besok?']);
    okLayanan(LaporkanPesan::class, $admin, ['pesan_id' => $m['id'], 'alasan' => 'Uji moderasi']);

    return ['unit' => $unit, 'admin' => $admin, 'guru' => $guru, 'ruang' => $ruang, 'thread' => $t['id']];
}

const HALAMAN_LAYANAN = [
    'jenis notifikasi' => ['/admin/sistem/notifikasi', 'Pengingat tagihan'],
    'perangkat WA' => ['/admin/sistem/perangkat-wa', 'WA Broadcast'],
    'log notifikasi' => ['/admin/sistem/log-notifikasi', 'Log'],
    'moderasi pesan' => ['/admin/sistem/moderasi-pesan', 'Uji moderasi'],
    'pengumuman' => ['/admin/layanan/pengumuman', 'Libur akhir semester'],
    'pesan' => ['/admin/layanan/pesan', 'Ust. Hasan'],
    'bantuan' => ['/admin/layanan/bantuan', 'Lupa kata sandi'],
    'basis pengetahuan' => ['/admin/layanan/basis-pengetahuan', 'Mengganti kata sandi'],
    'surat masuk' => ['/admin/layanan/surat-masuk', 'Kemenag Kota'],
    'surat keluar' => ['/admin/layanan/surat-keluar', 'Undangan rapat wali'],
    'templat surat' => ['/admin/layanan/templat-surat', 'Keterangan santri'],
    'rapat' => ['/admin/layanan/rapat', 'Rapat evaluasi semester'],
    'survei' => ['/admin/layanan/survei', 'Kepuasan layanan'],
    'e-voting' => ['/admin/layanan/e-voting', 'Ketua OSIS'],
    'buku tamu' => ['/admin/layanan/buku-tamu', 'Pak Budi'],
    'perpustakaan' => ['/admin/layanan/perpustakaan', 'Fathul Qarib'],
    'sirkulasi' => ['/admin/layanan/sirkulasi', 'Fathul Qarib'],
    'inventaris' => ['/admin/sarpras/inventaris', 'Proyektor'],
    'kerusakan' => ['/admin/sarpras/kerusakan', 'Lampu mati'],
    'peminjaman' => ['/admin/sarpras/peminjaman', 'Presentasi'],
    'pemeliharaan' => ['/admin/sarpras/pemeliharaan', 'Servis AC'],
    'bel' => ['/admin/sarpras/bel', 'Reguler'],
    'suara bel' => ['/admin/sarpras/suara-bel', 'Masuk kelas (TTS)'],
    'alumni' => ['/admin/layanan/alumni', 'Fulan bin Fulan'],
    'info alumni' => ['/admin/layanan/info-alumni', 'Beasiswa Timur Tengah'],
];

it('membuka setiap layar Fase 8 dengan data terisi', function () {
    $d = dataLayananUi();
    masukSebagai($d['admin']);

    foreach (HALAMAN_LAYANAN as $nama => [$url, $teks]) {
        $res = $this->get($url);
        expect($res->status())->toBe(200, $nama);
        $res->assertSee($teks, false);
    }
});

it('membuka setiap modal aksi Fase 8 tanpa galat formulir', function () {
    $d = dataLayananUi();
    masukSebagai($d['admin']);

    $kepala = [
        ManageNotifikasiJenis::class => ['pengaturan', 'push'], ManageWaDevice::class => ['tambah'],
        ManagePengumuman::class => ['buat'], ManageTiket::class => ['ajukan'], ManageKbArtikel::class => ['tambah'],
        ManageSuratMasuk::class => ['catat'], ManageSuratKeluar::class => ['buat'], ManageSuratTemplate::class => ['tambah'],
        ManageRapat::class => ['jadwalkan'], ManageSurvei::class => ['buat'], ManageEvoting::class => ['buat'], ManageBukuTamu::class => ['catat'],
        ManagePerpustakaanBuku::class => ['tambah'], ManagePerpustakaanPinjam::class => ['pinjam', 'kembali'],
        ManageInventaris::class => ['tambah'], ManageLaporanKerusakan::class => ['lapor'], ManageSarprasPeminjaman::class => ['ajukan'],
        ManagePemeliharaanJadwal::class => ['tambah'], ManageBelProfil::class => ['bunyikan', 'tambah'], ManageBelSuara::class => ['tambah'],
        ManageAlumni::class => ['tracerAngkatan', 'tambah', 'rekap'], ManageAlumniInfo::class => ['tambah'],
    ];

    foreach ($kepala as $halaman => $aksi) {
        $lw = Livewire::test($halaman)->assertOk();

        foreach ($aksi as $nama) {
            $lw->mountAction(TestAction::make($nama)->table())->assertHasNoErrors()->assertActionMounted(TestAction::make($nama)->table());
            $lw->call('unmountAction');
        }
    }

    $baris = [
        [ManageNotifikasiJenis::class, 'ubah', NotifikasiJenis::query()->where('kode', 'pengumuman')->firstOrFail()],
        [ManageTiket::class, 'lihat', Tiket::query()->firstOrFail()],
        [ManageRapat::class, 'notulen', Rapat::query()->firstOrFail()],
        [ManageSurvei::class, 'hasil', Survei::query()->firstOrFail()],
        [ManageEvoting::class, 'pilih', Evoting::query()->firstOrFail()],
        [ManagePerpustakaanBuku::class, 'eksemplar', PerpustakaanBuku::query()->firstOrFail()],
        [ManageLaporanKerusakan::class, 'lihat', LaporanKerusakan::query()->firstOrFail()],
        [ManageLaporanKerusakan::class, 'tugaskan', LaporanKerusakan::query()->firstOrFail()],
        [ManagePemeliharaanJadwal::class, 'catat', PemeliharaanJadwal::query()->firstOrFail()],
        [ManageBelProfil::class, 'lihat', BelProfil::query()->firstOrFail()],
        [ManageBelProfil::class, 'atur', BelProfil::query()->firstOrFail()],
    ];

    foreach ($baris as [$halaman, $nama, $record]) {
        Livewire::test($halaman)->mountAction(TestAction::make($nama)->table($record))->assertHasNoErrors()->assertActionMounted(TestAction::make($nama)->table($record));
    }

    // Isi survei oleh ustadz (responden) memakai formulir dinamis per pertanyaan.
    masukSebagai($d['guru']);
    Livewire::test(ManageSurvei::class)->mountAction(TestAction::make('isi')->table(Survei::query()->firstOrFail()))->assertHasNoErrors();
});

it('mengirim pesan dari halaman chat dan menandai percakapan sudah dibaca', function () {
    $d = dataLayananUi();
    masukSebagai($d['admin']);

    expect(HalamanPesan::getNavigationBadge())->toBe('1');

    Livewire::test(HalamanPesan::class)
        ->call('pilih', $d['thread'])
        ->assertSee('rapat jadi besok')
        ->set('isi', 'Insya Allah jadi.')
        ->call('kirim')
        ->assertSet('isi', '')
        ->assertSee('Insya Allah jadi.');

    expect(HalamanPesan::getNavigationBadge())->toBeNull()
        ->and(PesanThread::query()->findOrFail($d['thread'])->pesan()->count())->toBe(2);
});

it('menyembunyikan layar modul Fase 8 yang dimatikan dan membatasi layar per peran', function () {
    $d = dataLayananUi();

    foreach (['perpustakaan', 'evoting', 'bel_digital', 'alumni'] as $modul) {
        app(FeatureFlags::class)->set($modul, false);
    }
    masukSebagai($d['admin']);
    foreach (['/admin/layanan/perpustakaan', '/admin/layanan/sirkulasi', '/admin/layanan/e-voting', '/admin/sarpras/bel', '/admin/sarpras/suara-bel', '/admin/layanan/alumni'] as $url) {
        expect($this->get($url)->status())->toBe(403, $url);
    }

    masukSebagai(pengguna('santri', [$d['unit']]));
    foreach (['/admin/sistem/notifikasi', '/admin/sistem/perangkat-wa', '/admin/layanan/surat-masuk', '/admin/sarpras/inventaris', '/admin/sistem/moderasi-pesan'] as $url) {
        expect($this->get($url)->status())->toBe(403, $url);
    }
});

it('memasang Panduan & Contoh di layar utama Fase 8', function () {
    masukSebagai(admin());

    foreach (['layanan-pesan', 'layanan-pengumuman', 'layanan-tiket', 'layanan-surat-keluar', 'layanan-sirkulasi', 'sarpras-kerusakan', 'sarpras-bel',
        'layanan-evoting', 'sistem-notifikasi', 'layanan-alumni'] as $v) {
        expect(view("panduan.{$v}")->render())->toContain('nq-panduan-contoh');
    }

    $this->get('/admin/layanan/surat-keluar')->assertOk()->assertSee('nq-panduan-tab-panduan', false);
    $this->get('/admin/sarpras/bel')->assertOk()->assertSee('nq-panduan-tab-panduan', false);
    // D-130: slide-over (Pemandu AI · Tur) ada di semua halaman; tab Panduan hanya bila kontennya ada.
    $this->get('/admin/sarpras/suara-bel')->assertOk()->assertSee('nq-panduan-tombol', false)->assertDontSee('nq-panduan-tab-panduan', false);
});
