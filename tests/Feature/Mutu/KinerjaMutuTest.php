<?php

use App\Actions\Kinerja\CatatHasilSupervisi;
use App\Actions\Kinerja\IsiAdministrasiUstadz;
use App\Actions\Kinerja\JadwalkanSupervisi;
use App\Actions\Kinerja\SimpanInstrumenSupervisi;
use App\Actions\Kinerja\SimpanPenilaianKinerja;
use App\Actions\Kinerja\SimpanPortofolio;
use App\Actions\Kinerja\SimpanTugasTambahan;
use App\Actions\Kinerja\VerifikasiAdministrasiUstadz;
use App\Actions\Mutu\LampirkanBuktiAkreditasi;
use App\Actions\Mutu\MajukanTahapSpmi;
use App\Actions\Mutu\PerbaruiProgresRkt;
use App\Actions\Mutu\PerbaruiRaporPondok;
use App\Actions\Mutu\SimpanButirAkreditasi;
use App\Actions\Mutu\SimpanDokumenResmi;
use App\Actions\Mutu\SimpanRktProgram;
use App\Actions\Mutu\SimpanSiklusSpmi;
use App\Actions\Mutu\SimpanSop;
use App\Actions\Mutu\SimpanStrukturOrganisasi;
use App\Actions\Mutu\TerbitkanVersiSop;
use App\Agent\ResultStatus;
use App\Enums\StatusRkt;
use App\Enums\StatusSop;
use App\Enums\TahapSpmi;
use App\Filament\Pages\Mutu\AnalitikAkademikPage;
use App\Filament\Pages\Mutu\EvaluasiMudirPage;
use App\Filament\Pages\Mutu\KesiapanData;
use App\Filament\Pages\Mutu\RaporKinerja;
use App\Filament\Pages\Mutu\RaporPondokPage;
use App\Filament\Resources\AdministrasiUstadz\Pages\ManageAdministrasiUstadz;
use App\Filament\Resources\AkreditasiButir\AkreditasiButirResource;
use App\Filament\Resources\AkreditasiButir\Pages\ManageAkreditasiButir;
use App\Filament\Resources\DokumenResmi\Pages\ManageDokumenResmi;
use App\Filament\Resources\PenilaianKinerja\Pages\ManagePenilaianKinerja;
use App\Filament\Resources\PenilaianKinerja\PenilaianKinerjaResource;
use App\Filament\Resources\PortofolioPegawai\Pages\ManagePortofolioPegawai;
use App\Filament\Resources\RktProgram\Pages\ManageRktProgram;
use App\Filament\Resources\Sop\Pages\ManageSop;
use App\Filament\Resources\SpmiSiklus\Pages\ManageSpmiSiklus;
use App\Filament\Resources\StrukturOrganisasi\Pages\ManageStrukturOrganisasi;
use App\Filament\Resources\Supervisi\Pages\ManageSupervisi;
use App\Filament\Resources\SupervisiInstrumen\Pages\ManageSupervisiInstrumen;
use App\Filament\Resources\TugasTambahan\Pages\ManageTugasTambahan;
use App\Models\AdministrasiUstadz;
use App\Models\AuditLog;
use App\Models\DokumenResmi;
use App\Models\RktProgram;
use App\Models\Sop;
use App\Models\SpmiSiklus;
use App\Models\Supervisi;
use App\Models\User;
use App\Support\FeatureFlags;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Kinerja Ustadz (SPEC §6.8) & Mutu Pondok (§6.9): Action (izin, aturan, audit) dan setiap layar baru.
*/

function okMutu(string $action, User $user, array $input): array
{
    $r = jalankan($action, $user, $input);
    expect($r->status)->toBe(ResultStatus::Ok, $action.': '.$r->message);

    return $r->data;
}

/** Data Fase 9 yang mengisi setiap layar: supervisi, checklist, RKT, SOP, dokumen, struktur, SPMI, PKG, akreditasi. */
function dataMutu(): array
{
    hariUji('2026-12-14 09:00:00');
    app(FeatureFlags::class)->set('pkg', true);
    app(FeatureFlags::class)->set('akreditasi', true);

    $k = kelasAbsen(2, unit('TMI', 'tmi'));
    $unit = $k['unit'];
    $admin = admin();
    $ustadz = $k['ustadz'];
    $wakil = pengguna('wakil_kurikulum', [$unit], ['name' => 'Wakil Kurikulum']);

    $instrumen = okMutu(SimpanInstrumenSupervisi::class, $admin, ['unit_id' => $unit->id, 'nama' => 'Instrumen Kelas', 'jenis' => 'pembelajaran', 'butir' => [
        ['kode' => 'A', 'aspek' => 'Membuka pelajaran', 'bobot' => 2], ['kode' => 'B', 'aspek' => 'Metode aktif', 'bobot' => 1], ['kode' => 'C', 'aspek' => 'Menutup pelajaran', 'bobot' => 1],
    ]])['id'];
    $sup = okMutu(JadwalkanSupervisi::class, $wakil, ['pegawai_id' => $ustadz->id, 'supervisi_instrumen_id' => $instrumen, 'tanggal' => '2026-12-10', 'kelas_id' => $k['kelas']->id])['id'];
    $terjadwal = okMutu(JadwalkanSupervisi::class, $wakil, ['pegawai_id' => $ustadz->id, 'supervisi_instrumen_id' => $instrumen, 'tanggal' => '2026-12-20'])['id'];
    okMutu(CatatHasilSupervisi::class, $wakil, ['supervisi_id' => $sup, 'skor' => ['A' => 4, 'B' => 3, 'C' => 2], 'catatan' => 'Runtut.']);

    $adm = okMutu(IsiAdministrasiUstadz::class, $ustadz->user, ['butir' => 'prota', 'tautan' => 'https://drive.example.test/prota']);
    okMutu(IsiAdministrasiUstadz::class, $ustadz->user, ['butir' => 'prosem', 'tautan' => 'https://drive.example.test/prosem']);
    okMutu(VerifikasiAdministrasiUstadz::class, $wakil, ['administrasi_ustadz_id' => $adm['id'], 'keputusan' => 'diverifikasi']);
    okMutu(SimpanTugasTambahan::class, $admin, ['pegawai_id' => $ustadz->id, 'tugas' => 'Pembina pramuka', 'mulai' => '2026-07-01', 'jam_ekuivalen' => 2]);
    okMutu(SimpanPortofolio::class, $ustadz->user, ['jenis' => 'pelatihan', 'judul' => 'Pelatihan modul ajar', 'tanggal' => '2026-10-01']);
    okMutu(SimpanPenilaianKinerja::class, $admin, ['pegawai_id' => $ustadz->id, 'jenis' => 'pkg', 'tahun' => 2026,
        'kompetensi' => array_fill_keys(SimpanPenilaianKinerja::KOMPETENSI_PKG, 3)]);

    $rkt = okMutu(SimpanRktProgram::class, $admin, ['unit_id' => $unit->id, 'tahun' => 2026, 'bidang' => 'kurikulum', 'nama' => 'Workshop modul ajar',
        'pj_user_id' => $ustadz->user_id, 'anggaran' => 7_500_000, 'mulai' => '2026-01-01', 'selesai' => '2026-12-31'])['id'];
    $dok = okMutu(SimpanDokumenResmi::class, $admin, ['jenis' => 'sk', 'nomor' => '012/SK/TMI/2026', 'judul' => 'SK Tata Tertib Santri',
        'isi_teks' => 'Mengatur seragam, gawai, dan sanksi pelanggaran.', 'kata_kunci' => 'disiplin'])['id'];
    okMutu(SimpanDokumenResmi::class, $admin, ['jenis' => 'sk', 'judul' => 'SK Skala Honorarium', 'isi_teks' => 'Rahasia gaji.', 'rahasia' => true]);
    $sop = okMutu(SimpanSop::class, $admin, ['kode' => 'SOP-KES-01', 'judul' => 'Penanganan santri sakit', 'bidang' => 'kesiswaan'])['id'];
    okMutu(TerbitkanVersiSop::class, $admin, ['sop_id' => $sop, 'isi' => '1. Bawa ke UKS.', 'berlaku_mulai' => '2026-07-01', 'dokumen_resmi_id' => $dok]);
    okMutu(SimpanStrukturOrganisasi::class, $admin, ['jabatan' => 'Mudir', 'user_id' => $admin->id, 'urutan' => 1]);
    $spmi = okMutu(SimpanSiklusSpmi::class, $admin, ['tahun' => 2026, 'standar' => 'Standar proses', 'target' => 'Jurnal ≥ 90%'])['id'];
    $butir = okMutu(SimpanButirAkreditasi::class, $admin, ['standar' => 'Standar Proses', 'kode' => '1.1', 'uraian' => 'Perencanaan pembelajaran', 'bobot' => 2, 'skor' => 3])['id'];
    okMutu(LampirkanBuktiAkreditasi::class, $admin, ['akreditasi_butir_id' => $butir, 'keterangan' => 'SK tata tertib', 'dokumen_resmi_id' => $dok]);
    okMutu(PerbaruiRaporPondok::class, $admin, []);

    return compact('unit', 'admin', 'ustadz', 'wakil', 'sup', 'terjadwal', 'adm', 'rkt', 'sop', 'spmi', 'dok') + ['kelas' => $k['kelas']];
}

it('mencatat hasil supervisi dengan nilai berbobot, sekali saja, dan tercatat di audit', function () {
    $d = dataMutu();
    $s = Supervisi::query()->findOrFail($d['sup']);

    expect($s->status->value)->toBe('selesai')
        ->and((float) $s->nilai)->toBe(81.25)
        ->and(AuditLog::query()->where('action', 'kinerja.catat_hasil_supervisi')->count())->toBe(1);

    $ulang = jalankan(CatatHasilSupervisi::class, $d['wakil'], ['supervisi_id' => $d['sup'], 'skor' => ['A' => 1, 'B' => 1, 'C' => 1]]);
    expect($ulang->status)->toBe(ResultStatus::Rejected);

    // Butir instrumen yang belum diberi skor ditolak validasi.
    expect(fn () => jalankan(CatatHasilSupervisi::class, $d['wakil'], ['supervisi_id' => $d['terjadwal'], 'skor' => ['A' => 4]]))
        ->toThrow(ValidationException::class);
});

it('checklist administrasi: ustadz mengisi miliknya, tidak dapat memverifikasi, dan kirim ulang mereset status', function () {
    $d = dataMutu();

    expect(fn () => jalankan(VerifikasiAdministrasiUstadz::class, $d['ustadz']->user, ['administrasi_ustadz_id' => $d['adm']['id'], 'keputusan' => 'diverifikasi']))
        ->toThrow(AuthorizationException::class);

    okMutu(IsiAdministrasiUstadz::class, $d['ustadz']->user, ['butir' => 'prota', 'tautan' => 'https://drive.example.test/prota-v2']);
    expect(AdministrasiUstadz::query()->findOrFail($d['adm']['id'])->status->value)->toBe('diunggah');

    expect(fn () => jalankan(VerifikasiAdministrasiUstadz::class, $d['wakil'], ['administrasi_ustadz_id' => $d['adm']['id'], 'keputusan' => 'ditolak']))
        ->toThrow(ValidationException::class);
});

it('SOP berversi: versi baru berlaku tanpa menghapus versi lama, lalu dapat dicabut', function () {
    $d = dataMutu();
    okMutu(TerbitkanVersiSop::class, $d['admin'], ['sop_id' => $d['sop'], 'isi' => '1. Bawa ke UKS. 2. Kabari wali.', 'berlaku_mulai' => '2026-12-01']);

    $sop = Sop::query()->findOrFail($d['sop']);
    expect($sop->versi_berlaku)->toBe(2)->and($sop->status)->toBe(StatusSop::Berlaku)->and($sop->versi()->count())->toBe(2);

    okMutu(SimpanSop::class, $d['admin'], ['sop_id' => $sop->id, 'kode' => $sop->kode, 'judul' => $sop->judul, 'bidang' => $sop->bidang, 'cabut' => true]);
    expect($sop->fresh()?->status)->toBe(StatusSop::Dicabut)->and($sop->versi()->count())->toBe(2);
});

it('RKT: progres dapat diperbarui PJ, status otomatis, pengguna lain ditolak', function () {
    $d = dataMutu();

    okMutu(PerbaruiProgresRkt::class, $d['ustadz']->user, ['rkt_program_id' => $d['rkt'], 'progres' => 100, 'realisasi' => 7_250_000]);
    $p = RktProgram::query()->findOrFail($d['rkt']);
    expect($p->status)->toBe(StatusRkt::Selesai)->and($p->realisasi)->toBe(7_250_000);

    expect(fn () => jalankan(PerbaruiProgresRkt::class, pengguna('ustadz', [$d['unit']]), ['rkt_program_id' => $d['rkt'], 'progres' => 10]))
        ->toThrow(AuthorizationException::class);
});

it('SPMI maju per tahap dan menyimpan catatan tahap sebelumnya', function () {
    $d = dataMutu();
    okMutu(MajukanTahapSpmi::class, $d['admin'], ['spmi_siklus_id' => $d['spmi'], 'catatan' => 'Standar disahkan.']);

    $s = SpmiSiklus::query()->findOrFail($d['spmi']);
    expect($s->tahap)->toBe(TahapSpmi::Penetapan->berikutnya())
        ->and($s->catatan_tahap[TahapSpmi::Penetapan->value]['catatan'] ?? null)->toBe('Standar disahkan.');
});

it('dokumen resmi dapat dicari (kata kunci, nomor) dan dokumen rahasia tersembunyi bagi non-pengelola', function () {
    $d = dataMutu();

    // Kata kunci & nomor (indeks FULLTEXT InnoDB baru terisi saat commit, jadi isi dokumen tidak diuji di dalam transaksi tes).
    expect(DokumenResmi::query()->scopes(['cari' => ['disiplin']])->pluck('judul')->all())->toBe(['SK Tata Tertib Santri'])
        ->and(DokumenResmi::query()->scopes(['cari' => ['012/SK']])->pluck('judul')->all())->toBe(['SK Tata Tertib Santri'])
        ->and(DokumenResmi::query()->scopes(['cari' => ['tidakada']])->count())->toBe(0);

    masukSebagai(pengguna('mudir', [$d['unit']]));
    Livewire::test(ManageDokumenResmi::class)->assertSee('SK Tata Tertib Santri')->assertDontSee('SK Skala Honorarium');

    masukSebagai($d['admin']);
    Livewire::test(ManageDokumenResmi::class)->assertSee('SK Skala Honorarium');
});

it('PKG dan akreditasi tertutup bila feature flag mati', function () {
    $d = dataMutu();
    app(FeatureFlags::class)->set('pkg', false);
    app(FeatureFlags::class)->set('akreditasi', false);
    masukSebagai($d['admin']);

    expect(PenilaianKinerjaResource::canAccess())->toBeFalse()
        ->and(AkreditasiButirResource::canAccess())->toBeFalse();

    $r = jalankan(SimpanPenilaianKinerja::class, $d['admin'], ['pegawai_id' => $d['ustadz']->id, 'jenis' => 'pkg', 'tahun' => 2027,
        'kompetensi' => array_fill_keys(SimpanPenilaianKinerja::KOMPETENSI_PKG, 4)]);
    expect($r->status)->not->toBe(ResultStatus::Ok);
});

const HALAMAN_MUTU = [
    'rapor kinerja' => ['/admin/kinerja/rapor', 'Ust. 7A'],
    'supervisi' => ['/admin/kinerja/supervisi', 'Instrumen Kelas'],
    'instrumen' => ['/admin/kinerja/instrumen-supervisi', 'Instrumen Kelas'],
    'checklist' => ['/admin/kinerja/administrasi', 'Program tahunan'],
    'pkg' => ['/admin/kinerja/pkg', 'PKG'],
    'portofolio' => ['/admin/kinerja/portofolio', 'Pelatihan modul ajar'],
    'tugas tambahan' => ['/admin/kinerja/tugas-tambahan', 'Pembina pramuka'],
    'rapor pondok' => ['/admin/mutu/rapor-pondok', 'Hasil belajar'],
    'kesiapan data' => ['/admin/mutu/kesiapan-data', 'Data kurang'],
    'evaluasi mudir' => ['/admin/mutu/evaluasi', 'Rata-rata skor kinerja'],
    'analitik' => ['/admin/mutu/analitik', 'Analitik Akademik'],
    'rkt' => ['/admin/mutu/rkt', 'Workshop modul ajar'],
    'sop' => ['/admin/mutu/sop', 'SOP-KES-01'],
    'struktur' => ['/admin/mutu/struktur', 'Mudir'],
    'dokumen' => ['/admin/mutu/dokumen', 'SK Tata Tertib Santri'],
    'akreditasi' => ['/admin/mutu/akreditasi', 'Perencanaan pembelajaran'],
    'spmi' => ['/admin/mutu/spmi', 'Standar proses'],
];

it('membuka setiap layar Fase 9 dengan data terisi', function () {
    $d = dataMutu();
    masukSebagai($d['admin']);

    foreach (HALAMAN_MUTU as $nama => [$url, $teks]) {
        $res = $this->get($url);
        expect($res->status())->toBe(200, $nama);
        $res->assertSee($teks, false);
    }
});

it('membuka setiap modal aksi Fase 9 tanpa galat formulir', function () {
    $d = dataMutu();
    masukSebagai($d['admin']);

    $kepala = [
        ManageSupervisi::class => ['jadwalkan'], ManageSupervisiInstrumen::class => ['tambah'], ManagePenilaianKinerja::class => ['nilai'],
        ManagePortofolioPegawai::class => ['tambah'], ManageTugasTambahan::class => ['tambah'], ManageRktProgram::class => ['tambah'],
        ManageSop::class => ['tambah'], ManageStrukturOrganisasi::class => ['tambah'], ManageDokumenResmi::class => ['tambah'],
        ManageAkreditasiButir::class => ['tambah'], ManageSpmiSiklus::class => ['tambah'],
    ];

    foreach ($kepala as $halaman => $aksi) {
        $lw = Livewire::test($halaman)->assertOk();

        foreach ($aksi as $nama) {
            $lw->mountAction(TestAction::make($nama)->table())->assertHasNoErrors()->assertActionMounted(TestAction::make($nama)->table());
            $lw->call('unmountAction');
        }
    }

    $baris = [
        [ManageSupervisi::class, 'hasil', Supervisi::query()->findOrFail($d['terjadwal'])],
        [ManageSupervisi::class, 'lihat', Supervisi::query()->findOrFail($d['sup'])],
        [ManageRktProgram::class, 'progres', RktProgram::query()->findOrFail($d['rkt'])],
        [ManageSop::class, 'versi', Sop::query()->findOrFail($d['sop'])],
        [ManageSop::class, 'riwayat', Sop::query()->findOrFail($d['sop'])],
        [ManageSpmiSiklus::class, 'maju', SpmiSiklus::query()->findOrFail($d['spmi'])],
        [ManageDokumenResmi::class, 'baca', DokumenResmi::query()->findOrFail($d['dok'])],
    ];

    foreach ($baris as [$halaman, $nama, $record]) {
        Livewire::test($halaman)->mountAction(TestAction::make($nama)->table($record))->assertHasNoErrors()->assertActionMounted(TestAction::make($nama)->table($record));
    }

    // Ustadz (pemilik) mengisi checklist; verifikator melihat tombol Verifikasi/Tolak pada kiriman baru.
    masukSebagai($d['ustadz']->user);
    Livewire::test(ManageAdministrasiUstadz::class)->mountAction(TestAction::make('isi')->table())->assertHasNoErrors();

    masukSebagai($d['wakil']);
    $baru = AdministrasiUstadz::query()->where('status', 'diunggah')->firstOrFail();
    Livewire::test(ManageAdministrasiUstadz::class)->assertTableActionVisible('verifikasi', $baru)->assertTableActionVisible('tolak', $baru);
});

it('membatasi layar per peran: ustadz hanya melihat kinerja & checklist miliknya', function () {
    $d = dataMutu();
    $lain = ustadzUji($d['unit'], 'Ust. Lain');
    okMutu(IsiAdministrasiUstadz::class, $lain->user, ['butir' => 'prota', 'tautan' => 'https://drive.example.test/lain']);

    masukSebagai($d['ustadz']->user);
    expect(RaporKinerja::canAccess())->toBeTrue()
        ->and(EvaluasiMudirPage::canAccess())->toBeFalse()
        ->and(AnalitikAkademikPage::canAccess())->toBeFalse()
        ->and(RaporPondokPage::canAccess())->toBeFalse()
        ->and(KesiapanData::canAccess())->toBeFalse();

    $this->get('/admin/kinerja/rapor')->assertOk()->assertSee('Ust. 7A')->assertDontSee('Ust. Lain');
    $this->get('/admin/mutu/evaluasi')->assertForbidden();
    Livewire::test(ManageAdministrasiUstadz::class)->assertCanSeeTableRecords(AdministrasiUstadz::query()->where('pegawai_id', $d['ustadz']->id)->get())
        ->assertCanNotSeeTableRecords(AdministrasiUstadz::query()->where('pegawai_id', $lain->id)->get());
});
