<?php

use App\Accounting\CoaBawaan;
use App\Enums\StatusEvent;
use App\Enums\StatusKoperasi;
use App\Enums\StatusPeserta;
use App\Enums\StatusRapor;
use App\Enums\StatusUjian;
use App\Integrations\Ai\PenyediaPalsu;
use App\Models\AbsensiWajah;
use App\Models\AgentAksi;
use App\Models\AgentLogSesi;
use App\Models\AgentToken;
use App\Models\AiPemakaian;
use App\Models\AiTutorPesan;
use App\Models\AiTutorSesi;
use App\Models\Akun;
use App\Models\Alumni;
use App\Models\AuditLog;
use App\Models\Berita;
use App\Models\BidangStudi;
use App\Models\BuktiTransfer;
use App\Models\CutiJenis;
use App\Models\FaceEmbedding;
use App\Models\FeatureFlag;
use App\Models\GajiKomponen;
use App\Models\GaleriFoto;
use App\Models\GaleriPondok;
use App\Models\Halaqah;
use App\Models\IjazahPengajuan;
use App\Models\Jadwal;
use App\Models\JurnalMengajar;
use App\Models\KalenderEvent;
use App\Models\KamarPenghuni;
use App\Models\KartuRfid;
use App\Models\KedatanganSantri;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\KoperasiShu;
use App\Models\LaporanKepribadian;
use App\Models\LaporanPerundungan;
use App\Models\Mapel;
use App\Models\MasaKhidmat;
use App\Models\Nilai;
use App\Models\Pegawai;
use App\Models\Pembayaran;
use App\Models\PengaturanRapor;
use App\Models\Penjualan;
use App\Models\PerangkatAbsen;
use App\Models\PeriodeAkuntansi;
use App\Models\Persetujuan;
use App\Models\PersetujuanData;
use App\Models\Rapor;
use App\Models\Remedial;
use App\Models\RencanaAjar;
use App\Models\RewardPegawai;
use App\Models\Santri;
use App\Models\SetoranHafalan;
use App\Models\Setting;
use App\Models\Skl;
use App\Models\Soal;
use App\Models\Sop;
use App\Models\SopKonfirmasi;
use App\Models\SpmbPendaftar;
use App\Models\SuratPanggilan;
use App\Models\Tagihan;
use App\Models\TahfidzCapaian;
use App\Models\TahunAjaran;
use App\Models\TempelRfid;
use App\Models\Tugas;
use App\Models\TurProgres;
use App\Models\Ujian;
use App\Models\UjianEvent;
use App\Models\UjianEventPeserta;
use App\Models\UjianLisanGiliran;
use App\Models\UjianLisanMajelis;
use App\Models\UjianPeserta;
use App\Models\UjianSesiPengawas;
use App\Models\UjianTulisHasil;
use App\Models\UjianTulisJadwal;
use App\Models\UksKunjungan;
use App\Models\Unit;
use App\Models\User;
use App\Models\Wali;
use App\Models\Yayasan;
use App\Queries\Keuangan\SaldoAkun;
use App\Queries\Organisasi\SusunanPengurus;
use App\Queries\Ujian\RadarUjian;
use App\Support\Peran;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Demo12d1Seeder;
use Database\Seeders\Demo12d2Seeder;
use Database\Seeders\Demo12e1Seeder;
use Database\Seeders\Demo12e2Seeder;
use Database\Seeders\Demo12e3Seeder;
use Database\Seeders\Demo12fSeeder;
use Database\Seeders\Demo12g2Seeder;
use Database\Seeders\Demo12gSeeder;
use Database\Seeders\DemoUjianSeeder;
use Database\Seeders\KurikulumTmiSeeder;
use Database\Seeders\ProductionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
    // Riwayat demo dihitung mundur dari hari ini dan melewati libur semester (21 Des 2026–2 Jan 2027), jadi tanggal dikunci.
    hariUji('2026-12-24 21:00:00');
    Storage::fake('public'); // DemoPublikSeeder menyalin foto galeri & berkas SPMB (Fase 10)
    Storage::fake('local');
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
    expect(Kelas::query()->count())->toBe(47) // 18 + 8 rombel dua jalur (Tahap 12B) + 6 kelas riwayat TA lampau (Tahap 12D-1) + 15 rombel riwayat lulusan (Tahap 12D-2)
        ->and(Santri::query()->count())->toBe(581) // 540 + 1 pendaftar SPMB yang sudah daftar ulang (Fase 10) + 36 santri dua rombel (Tahap 12B) + 4 lulusan (Tahap 12D-2)
        ->and(Wali::query()->count())->toBe(763) // 4 ayah lulusan (Tahap 12D-2) + wali pendaftar SPMB + wali demo portal + 36 wali santri dua rombel + 21 ayah pelengkap rapor (D-177)
        ->and(Pegawai::query()->where('jenis', 'ustadz')->count())->toBe(46) // 45 + akun musyrif@ (Fase 5)
        ->and(KelasSantri::query()->where('status', 'aktif')->count())->toBe(614) // 540 + 36 santri baru + 38 rombel kedua; santri hasil SPMB belum ditempatkan
        ->and(Jadwal::query()->count())->toBeGreaterThan(0)
        ->and(Wali::query()->has('santri', '>', 1)->count())->toBeGreaterThan(0)
        ->and(Pegawai::query()->whereHas('user', fn ($query) => $query->where('email', 'wali-kelas@nuqth.test'))->sole()->kelasPerwalian()->exists())->toBeTrue();

    // Pelengkap demo 12D-1 (D-177): dijalankan lagi tidak menambah baris dan tidak menimpa isian pengguna.
    $hitung = fn (): array => array_map(fn (string $t): int => DB::table($t)->count(), ['santri', 'wali', 'kelas', 'rapor', 'nilai', 'ekskul_anggota', 'dokumen_verifikasi']);
    $santriInt = Santri::query()->whereHas('kelas', fn ($q) => $q->where('nama', '1 Int A'))->firstOrFail();
    expect($santriInt->foto)->not->toBeNull();
    $santriInt->forceFill(['nama_arab' => 'اسم من المستخدم', 'asal_sekolah' => 'Isian pengguna'])->save();
    $sebelum = $hitung();
    $this->seed(Demo12d1Seeder::class);
    expect($hitung())->toBe($sebelum)
        ->and($santriInt->fresh()->only(['nama_arab', 'asal_sekolah']))->toBe(['nama_arab' => 'اسم من المستخدم', 'asal_sekolah' => 'Isian pengguna']);

    // Tahap 12D-2: transkrip & ijazah ber-QR, empat keadaan pengajuan, alumni lama tanpa santri_id.
    $hitungIjazah = fn (): array => array_map(fn (string $t): int => DB::table($t)->count(), ['transkrip', 'ijazah', 'ijazah_pengajuan', 'alumni', 'alumni_berkas', 'tracer_study', 'nilai_ujian_sekolah', 'nilai_ujian_praktik', 'komponen_ujian_praktik', 'tagihan', 'dokumen_verifikasi']);
    $sebelum = $hitungIjazah();
    expect(array_slice($sebelum, 0, 6))->toBe([10, 2, 4, 24, 3, 2])
        ->and(IjazahPengajuan::query()->withoutGlobalScopes()->pluck('status')->countBy(fn ($s) => $s->value)->all())->toEqual(['terbit' => 1, 'terverifikasi' => 1, 'diajukan' => 2])
        ->and(Alumni::query()->whereNull('angkatan_ke')->count())->toBe(0)
        ->and(Alumni::query()->whereHas('user', fn ($q) => $q->where('email', 'alumni@nuqth.test'))->sole()->santri_id)->toBeNull();
    $this->seed(Demo12d2Seeder::class);
    expect($hitungIjazah())->toBe($sebelum);

    // Tahap 12E-1: sesi, hasil, dan kelompok potensi; dijalankan lagi tidak menambah baris.
    $hitungPotensi = fn (): array => array_map(fn (string $t): int => DB::table($t)->count(), ['potensi_sesi', 'potensi_grouping', 'potensi_hasil', 'potensi_lembar', 'potensi_instrumen', 'potensi_butir', 'dokumen_verifikasi']);
    $sebelum = $hitungPotensi();
    expect(array_slice($sebelum, 0, 3))->toBe([8, 1, 86])->and(DB::table('dokumen_verifikasi')->where('kode', 'like', 'KM.%')->count())->toBeGreaterThan(0);
    $this->seed(Demo12e1Seeder::class);
    $this->seed(Demo12e2Seeder::class);
    expect($hitungPotensi())->toBe($sebelum)->and(DB::table('potensi_iq_eksternal')->whereNotNull('diverifikasi_at')->count())->toBe(1)
        ->and(DB::table('potensi_profil')->orderBy('id')->pluck('status')->all())->toBe(['DRAF', 'DISETUJUI_BK', 'DISETUJUI_BK', 'DRAF']);

    // Tahap 12E-3: rekaman setoran dan laporan kepribadian; dijalankan lagi tidak menambah baris.
    $hitungKepribadian = fn (): array => array_map(fn (string $t): int => DB::table($t)->count(), ['setoran_audio', 'laporan_kepribadian', 'prestasi_santri', 'dokumen_verifikasi', 'users']);
    $sebelum = $hitungKepribadian();
    $laporan = LaporanKepribadian::query()->withoutGlobalScopes()->with('santri')->orderBy('id')->get();
    expect(array_slice($sebelum, 0, 2))->toBe([3, 3])->and($laporan->map(fn (LaporanKepribadian $l): string => $l->status->value)->all())->toBe(['terbit', 'draf', 'terbit'])
        ->and($laporan[0]->data['talenta']['potensi']['sumber'])->toBe(['KM', 'EQ', 'SQ'])->and($laporan[0]->data['tahfidz']['rekaman'])->toBe(2)
        ->and($laporan[2]->santri->user_id)->not->toBeNull();
    $this->seed(Demo12e3Seeder::class);
    expect($hitungKepribadian())->toBe($sebelum);

    // Tahap 12F-1: shift, pesanan, opname, dan batas wali; dijalankan lagi tidak menambah baris, dan persediaan sama dengan akun 1301.
    $hitungKoperasi = fn (): array => array_map(fn (string $t): int => DB::table($t)->count(), ['koperasi_shift', 'koperasi_po', 'koperasi_terima', 'koperasi_opname', 'penjualan', 'jurnal']);
    $sebelum = $hitungKoperasi();
    expect(array_slice($sebelum, 0, 4))->toBe([2, 1, 1, 1])
        ->and(DB::table('koperasi_shift')->orderBy('id')->get(['status', 'selisih'])->map(fn ($s): array => [$s->status, $s->selisih])->all())->toBe([['diverifikasi', -1_000], ['buka', null]])
        ->and(DB::table('koperasi_po')->value('status'))->toBe('sebagian')
        ->and(DB::table('batas_belanja')->whereNotNull('batas_wali')->whereNotNull('pin_hash')->count())->toBe(1)
        ->and((int) DB::table('produk')->sum('nilai_stok'))->toBe(SaldoAkun::bersih((int) Akun::query()->where('kode', '1301')->value('id')));
    $this->seed(Demo12fSeeder::class);
    $this->seed(Demo12gSeeder::class);
    expect($hitungKoperasi())->toBe($sebelum);

    // Tahap 12G-2: SK 016, satu SPA per pengurus selain Pimpinan, dan disposisi dua tingkat; dijalankan ulang tidak menambah apa pun.
    $hitungSurat = fn (): array => [...DB::table('surat_keluar')->where('jenis_surat', '!=', 'umum')->selectRaw('jenis_surat, count(*) n')->groupBy('jenis_surat')->orderBy('jenis_surat')->pluck('n', 'jenis_surat')->all(),
        'profil' => DB::table('surat_profil')->count(), 'logo' => DB::table('surat_profil')->distinct()->count('logo'), 'masuk' => DB::table('surat_masuk')->count(), 'terusan' => DB::table('disposisi')->whereNotNull('induk_id')->count()];
    $surat = $hitungSurat();
    $this->seed(Demo12g2Seeder::class);
    expect($hitungSurat())->toBe($surat)->and($surat)->toMatchArray(['sk_pengurus' => 1, 'tugas' => 1, 'keterangan' => 1, 'profil' => 4, 'logo' => 4, 'terusan' => 2])
        ->and($surat['spa'])->toBe(DB::table('penugasan_pengurus')->whereNotNull('nomor_sk')->distinct()->count('pegawai_id') - 1)
        ->and(DB::table('surat_keluar')->where('jenis_surat', 'sk_pengurus')->value('nomor'))->toBe('016/SK-01/PPTDA/VII/2026')
        ->and(DB::table('surat_keluar')->where('jenis_surat', 'spa')->where('nomor', '001/SPA-01/PPTDA/VII/2026')->join('pegawai', 'pegawai.id', '=', 'surat_keluar.pegawai_id')->join('users', 'users.id', '=', 'pegawai.user_id')->value('users.email'))->toBe('ustadz-06@nuqth.test');

    // Tahap 12B: rombel murni dua jalur, X TKJ 1 dihuni santri 4 TMI A (10), 1 Int A (8), dan siswa formal murni (6).
    $isi = ['X TKJ 1' => 24, 'XI TKJ 1' => 6, 'XII TKJ 1' => 6, '7C' => 8, '4 TMI A' => 10, '1 Int A' => 8, '3 Int A' => 6, '6 Int A' => 6];

    // Kelas riwayat TA lampau (Tahap 12D-1) tidak punya anggota aktif.
    foreach (Kelas::query()->whereHas('tahunAjaran', fn ($q) => $q->where('is_aktif', true))->get() as $kelas) {
        expect($kelas->jumlahAnggotaAktif())->toBe($isi[$kelas->nama] ?? 30);
    }

    $tmi = Unit::query()->where('kode', 'TMI')->sole();
    expect(BidangStudi::query()->where('kode', 'like', 'TMI-%')->count())->toBe(8)
        ->and(Mapel::query()->withoutGlobalScopes()->where('unit_id', $tmi->id)->whereIn('kode', KurikulumTmiSeeder::KODE)->count())->toBe(29)
        ->and(Mapel::query()->withoutGlobalScopes()->where('unit_id', $tmi->id)->where('kode', 'DCT')->sole()->bobot_sks)->toBe(0)
        ->and(RencanaAjar::query()->withoutGlobalScopes()->distinct()->count('status'))->toBe(4)
        ->and(JurnalMengajar::query()->withoutGlobalScopes()->whereNotNull('foto')->count())->toBe(8)
        ->and(Jadwal::query()->withoutGlobalScopes()->whereHas('mapelKelas', fn ($q) => $q->withoutGlobalScopes()->whereHas('mapel', fn ($m) => $m->withoutGlobalScopes()->where('rumpun', 'kepesantrenan_tmi')))
            ->whereIn('kelas_id', Kelas::query()->where('tipe_rombel', 'formal')->select('id'))->count())->toBe(0);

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
        ->and(Soal::query()->withoutGlobalScopes()->whereNull('bank_soal_id')->count())->toBe(8)
        ->and(Ujian::query()->withoutGlobalScopes()->whereNull('bank_soal_id')->where('status', StatusUjian::Selesai->value)->whereNotNull('analisis')->count())->toBe(1)
        ->and(Ujian::query()->withoutGlobalScopes()->whereNull('bank_soal_id')->where('status', StatusUjian::Terbit->value)->count())->toBe(1)
        ->and(Tugas::query()->withoutGlobalScopes()->count())->toBe(2);

    // Tahap 12C-1: event ujian & CBT (lima tipe soal, selesai + menunggu koreksi + berjalan).
    $nahwu = Ujian::query()->withoutGlobalScopes()->where('judul', 'PAS Nahwu Kelas 4')->sole();
    expect(UjianEvent::query()->withoutGlobalScopes()->where('status', StatusEvent::Berlangsung->value)->count())->toBe(3)
        ->and(UjianEventPeserta::query()->whereNull('ruang_id')->whereHas('event', fn ($q) => $q->withoutGlobalScopes()->where('moda_utama', '!=', 'lisan'))->count())->toBe(0)
        ->and(Soal::query()->withoutGlobalScopes()->whereNotNull('bank_soal_id')->distinct()->count('jenis'))->toBe(5)
        ->and($nahwu->analisis['butir'])->toHaveCount(8)
        ->and($nahwu->peserta()->where('perlu_koreksi', true)->count())->toBeGreaterThan(0)
        ->and($nahwu->peserta()->whereNotNull('nilai')->count())->toBeGreaterThan(0)
        ->and(UjianPeserta::query()->where('status', StatusPeserta::Dikick->value)->count())->toBe(1)
        ->and(UjianPeserta::query()->whereHas('ujian', fn ($q) => $q->withoutGlobalScopes()->where('judul', 'PAS Fikih Kelas 1'))->where('status', StatusPeserta::Mengerjakan->value)->count())->toBe(6);

    // Tahap 12C-2: ujian tulis & lisan (radar bersih, presensi + nilai hari pertama, majelis sebagian dinilai).
    $tulis = UjianEvent::query()->withoutGlobalScopes()->where('nama', DemoUjianSeeder::TULIS)->sole();
    $lisan = UjianEvent::query()->withoutGlobalScopes()->where('nama', DemoUjianSeeder::LISAN)->sole();
    expect(RadarUjian::untuk($tulis))->toBe([])
        ->and(RadarUjian::untuk($lisan))->toBe([])
        ->and(UjianTulisJadwal::query()->where('ujian_event_id', $tulis->id)->count())->toBe(8)
        ->and(UjianSesiPengawas::query()->where('ujian_event_id', $tulis->id)->count())->toBeGreaterThan(0)
        ->and(UjianTulisHasil::query()->whereNotNull('nilai')->count())->toBeGreaterThan(0)
        ->and(UjianLisanMajelis::query()->where('ujian_event_id', $lisan->id)->count())->toBeGreaterThan(0)
        ->and(UjianLisanGiliran::query()->whereNotNull('nilai')->count())->toBe(3)
        ->and($lisan->layar_token)->not->toBeNull();

    // Fase 5: pembinaan (tetap sekali walau seeder dua kali).
    expect(Halaqah::query()->withoutGlobalScopes()->count())->toBe(2)
        ->and(SetoranHafalan::query()->withoutGlobalScopes()->count())->toBeGreaterThan(1000)
        ->and(TahfidzCapaian::query()->where('juz_penuh', '>=', 2)->count())->toBeGreaterThan(0)
        ->and(KamarPenghuni::query()->whereNull('selesai')->count())->toBeGreaterThan(0)
        ->and(SuratPanggilan::query()->withoutGlobalScopes()->where('otomatis', true)->where('status', 'terbit')->count())->toBeGreaterThanOrEqual(1)
        ->and(UksKunjungan::query()->withoutGlobalScopes()->where('prioritas', true)->count())->toBe(2)
        ->and(LaporanPerundungan::query()->withoutGlobalScopes()->count())->toBe(2);

    // Fase 6: keuangan inti (tetap sekali walau seeder dua kali; seluruh buku seimbang).
    $lalu = now()->subMonthNoOverflow();
    expect(Tagihan::query()->withoutGlobalScopes()->count())->toBe(723) // 180 santri TMI × (SPP + makan) × 2 bulan + 3 tunggakan lulusan (Tahap 12D-2)
        ->and(Tagihan::query()->withoutGlobalScopes()->where('status', 'lunas')->count())->toBeGreaterThan(100)
        ->and(Tagihan::query()->withoutGlobalScopes()->where('periode', $lalu->format('Y-m'))->where('status', 'belum')->count())->toBeGreaterThan(0)
        ->and(Pembayaran::query()->withoutGlobalScopes()->whereNotNull('jurnal_id')->count())->toBeGreaterThan(150)
        ->and(BuktiTransfer::query()->withoutGlobalScopes()->where('status', 'menunggu')->where('created_at', '<', now()->subDays(2))->count())->toBe(2)
        ->and(PeriodeAkuntansi::query()->where('tahun', $lalu->year)->where('bulan', $lalu->month)->sole()->ditutup())->toBeTrue()
        ->and(Persetujuan::query()->where('status', 'menunggu')->pluck('jenis')->map(fn ($j) => $j->value)->sort()->values()->all())->toBe(['pembatalan', 'transaksi_besar'])
        ->and(jurnalSemuaSeimbang())->toBeTrue();

    // Fase 10: galeri (3 hero + 8 unggulan, foto pendukung), berita, SPMB di semua status, wali demo multi-anak.
    expect(GaleriPondok::query()->where('slot_publik', 'hero')->count())->toBe(3)
        ->and(GaleriPondok::query()->where('slot_publik', 'unggulan')->count())->toBe(8)
        ->and(GaleriFoto::query()->count())->toBe(33)
        ->and(Berita::query()->count())->toBe(4)
        ->and(SpmbPendaftar::query()->count())->toBe(14)
        ->and(SpmbPendaftar::query()->distinct()->count('status'))->toBe(8)
        ->and(Wali::query()->whereHas('user', fn ($q) => $q->where('email', 'wali-santri@nuqth.test'))->sole()->santri()->count())->toBe(3)
        ->and(Santri::query()->whereHas('user', fn ($q) => $q->where('email', 'santri@nuqth.test'))->count())->toBe(1);

    // Fase 12: token agent contoh, antrean R2 lewat pipeline nyata, log & pemakaian AI, riwayat AI Tutor, status tur.
    expect(AgentToken::query()->where('nama', 'Asisten Tata Usaha')->count())->toBe(1)
        ->and(AgentAksi::query()->where('status', AgentAksi::MENUNGGU)->count())->toBeGreaterThanOrEqual(1)
        ->and(AgentAksi::query()->where('status', AgentAksi::DIEKSEKUSI)->count())->toBe(1)
        ->and(AgentAksi::query()->where('status', AgentAksi::DITOLAK)->count())->toBe(1)
        ->and(AgentLogSesi::query()->count())->toBe(30)
        ->and(AiPemakaian::query()->where('created_at', '>=', now()->subDays(14))->count())->toBeGreaterThan(100)
        ->and(AiTutorSesi::query()->count())->toBe(3)
        ->and(AiTutorSesi::query()->where('ditandai', true)->count())->toBe(1)
        ->and(AiTutorPesan::query()->where('isi', 'like', '%'.PenyediaPalsu::AYAT_CONTOH.'%')->exists())->toBeTrue()
        ->and(TurProgres::query()->count())->toBe(1);

    // Tahap 12F-2: SHU disahkan, dua reward disetujui, satu menunggu, dan satu belanja dengan saldo pegawai.
    expect(KoperasiShu::query()->withoutGlobalScopes()->sole()->status)->toBe(StatusKoperasi::Disahkan)
        ->and(RewardPegawai::query()->withoutGlobalScopes()->where('status', 'disetujui')->count())->toBe(2)
        ->and(RewardPegawai::query()->withoutGlobalScopes()->where('status', 'menunggu')->count())->toBe(1)
        ->and(Penjualan::query()->withoutGlobalScopes()->where('metode', 'saldo_pegawai')->count())->toBe(1)
        ->and((int) DB::table('saldo_pegawai_mutasi')->sum('jumlah'))->toBe(SaldoAkun::saldo(akunUji('2108')))
        ->and((int) DB::table('produk')->sum('nilai_stok'))->toBe(SaldoAkun::saldo(akunUji('1301')));

    // Tahap 12G-1: 31 posisi pondok, satu kosong, tiga orang merangkap, dan SOP bersasaran yang sebagian sudah dikonfirmasi.
    $pengurus = app(SusunanPengurus::class)->untuk(MasaKhidmat::query()->withoutGlobalScopes()->sole());
    expect($pengurus)->toHaveCount(31)
        ->and($pengurus->where('kosong', true)->pluck('jabatan')->all())->toBe(['Kabid. Inventaris'])
        ->and($pengurus->where('rangkap', true)->where('utama', true)->pluck('nama')->all())->toBe(['Ustzh. Nur Aisyah', 'Ustzh. Maryam', 'Ustzh. Zakiyah'])
        ->and(Sop::query()->withoutGlobalScopes()->where('kode', 'like', 'SOP-PDK-%')->where('status', 'berlaku')->count())->toBe(3)
        ->and(SopKonfirmasi::query()->count())->toBe(9);
});

it('ProductionSeeder memasang bagan akun ISAK 35 bawaan beserta akun sistem, idempoten', function () {
    $this->seed(ProductionSeeder::class);
    $this->seed(ProductionSeeder::class);

    expect(Akun::query()->count())->toBe(count(CoaBawaan::daftar()))
        ->and(Akun::query()->count())->toBe(75)
        ->and(Akun::query()->whereNotNull('kode_sistem')->count())->toBe(38)
        ->and(Akun::query()->where('is_kas_bank', true)->count())->toBe(5)
        ->and(Akun::query()->where('kode', '3201')->value('kode_sistem'))->toBe('aset_neto_dengan')
        ->and(GajiKomponen::query()->count())->toBe(4)
        ->and(GajiKomponen::query()->where('kode', 'PPH21')->value('akun_id'))->toBe(Akun::query()->where('kode', '2105')->value('id'))
        ->and(CutiJenis::query()->count())->toBe(4);
});
