<?php

use App\Actions\Akademik\KenaikanKelasMassal;
use App\Actions\Alumni\AktifkanAkunAlumni;
use App\Actions\Alumni\KonversiAlumni;
use App\Actions\Alumni\SimpanBerkasAlumni;
use App\Actions\Impor\ImporAlumni;
use App\Actions\Transkrip\TerbitkanTranskrip;
use App\Agent\Actor;
use App\Enums\JenisImpor;
use App\Enums\KegiatanAlumni;
use App\Enums\ProgramTmi;
use App\Enums\RumpunMapel;
use App\Enums\StatusKelasSantri;
use App\Enums\StatusSantri;
use App\Filament\Pages\DasborAlumni;
use App\Filament\Resources\Alumni\Pages\ManageAlumni;
use App\Models\Alumni;
use App\Models\AlumniBerkas;
use App\Models\AuditLog;
use App\Models\IjazahPengajuan;
use App\Models\KelasSantri;
use App\Models\TracerStudy;
use App\Models\Transkrip;
use App\Models\Unit;
use App\Models\User;
use App\Models\Wali;
use App\Notifications\Akun\TautanSetelUlangSandi;
use App\Queries\Alumni\RingkasanAlumni;
use App\Support\Impor\TemplateImpor;
use App\Support\Portal\KonteksPortal;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;

/* Tahap 12D-2 (6/8): alumni historis, konversi, akun, tracer, brankas, Portal Alumni (D-185). */

beforeEach(fn () => Storage::fake('local'));

function unitTmi(): Unit
{
    return Unit::query()->withoutGlobalScopes()->where('kode', 'TMI')->first() ?? unit('TMI', 'tmi');
}

function alumniLama(array $attrs = []): Alumni
{
    return Alumni::query()->create(['nama' => 'Hasan Basri', 'angkatan' => 1998, 'angkatan_ke' => 1, 'nama_angkatan' => 'Al-Fatih', 'no_induk' => '0123', 'unit_id' => unitTmi()->id, 'email' => 'hasan@nuqth.test', ...$attrs]);
}

/** Alumni lama berakun Portal aktif. */
function akunAlumni(array $attrs = []): Alumni
{
    $a = alumniLama($attrs);
    $a->forceFill(['user_id' => pengguna('alumni')->id])->save();

    return $a->refresh();
}

function simpanScan(Alumni $a, string $judul = 'Ijazah TMI 1998'): AlumniBerkas
{
    $path = 'alumni-berkas/'.uniqid().'.pdf';
    Storage::disk('local')->put($path, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");

    return AlumniBerkas::query()->findOrFail(jalankan(SimpanBerkasAlumni::class, Actor::system(), ['alumni_id' => $a->id, 'jenis' => 'ijazah', 'judul' => $judul, 'berkas_path' => $path])->data['id']);
}

it('mengimpor alumni lama dengan galat per baris, duplikat, dan sel rumus yang dinetralkan saat ekspor', function () {
    $tmi = unitTmi();
    $ada = alumniLama();
    expect(array_keys(TemplateImpor::kolom(JenisImpor::Alumni)))->toContain('nama', 'angkatan', 'angkatan_ke', 'no_induk');
    $baris = [
        ['nama' => 'Umar Said', 'angkatan' => '1998', 'angkatan_ke' => '1', 'phone' => '+6281234567890'],
        ['nama' => '=HYPERLINK("http://x")', 'angkatan' => '1999'],
        ['nama' => 'hasan  BASRI', 'angkatan' => '1998'],                    // sudah ada (nama + tahun)
        ['nama' => 'Orang Lain', 'angkatan' => '2001', 'no_induk' => '0123'], // sudah ada (NIS lama)
        ['nama' => 'UMAR SAID', 'angkatan' => '1998'],                       // ganda di berkas
        ['nama' => 'Tanpa Tahun', 'angkatan' => null],
        ['nama' => 'Tahun Aneh', 'angkatan' => '1800'],
    ];
    $input = ['unit_id' => $tmi->id, 'nama_berkas' => 'alumni.xlsx', 'baris' => $baris];
    $admin = pengguna('admin_unit', [$tmi]);

    $h = jalankan(ImporAlumni::class, $admin, $input);
    expect($h->data['ringkasan'])->toMatchArray(['total' => 7, 'valid' => 2, 'dilewati' => 2, 'galat' => 3])->and($h->data['disimpan'])->toBe(0)->and(Alumni::query()->count())->toBe(1);
    $h = jalankan(ImporAlumni::class, $admin, [...$input, 'simpan_sebagian' => true]);
    expect($h->data['disimpan'])->toBe(2)->and(Alumni::query()->where('nama', 'Umar Said')->sole()->santri_id)->toBeNull();
    // Diulang: tidak menggandakan.
    expect(jalankan(ImporAlumni::class, $admin, [...$input, 'simpan_sebagian' => true])->data['disimpan'])->toBe(0);

    $path = tempnam(sys_get_temp_dir(), 'al').'.xlsx';
    expect(app(RingkasanAlumni::class)->tulisExcel(Alumni::query(), $path))->toBe(3);
    $sel = [];
    $r = new Reader;
    $r->open($path);

    foreach ($r->getSheetIterator() as $lembar) {
        foreach ($lembar->getRowIterator() as $row) {
            $sel = [...$sel, ...$row->toArray()];
        }
    }

    $r->close();
    unlink($path);
    expect($sel)->toContain("'=HYPERLINK(\"http://x\")")->not->toContain('=HYPERLINK("http://x")')->and($ada->refresh()->nama)->toBe('Hasan Basri');
});

it('mengonversi lulusan menjadi alumni sekali saja dan melewati yang masih mondok', function () {
    $tmi = unitTmi();
    $mapel = [mapelRumpun($tmi, RumpunMapel::KepesantrenanTmi, 'NHW')];
    $s = lulusanUji($tmi, [2025 => 6], $mapel, ProgramTmi::Intensif);
    $akun = pengguna('santri');
    $s->forceFill(['user_id' => $akun->id])->save();
    alumniLama(['nama' => 'Teman', 'angkatan' => 2026, 'angkatan_ke' => 28, 'nama_angkatan' => 'Badr', 'email' => null, 'no_induk' => null]);

    foreach ([1, 2] as $_) {
        jalankan(KonversiAlumni::class, Actor::system(), ['santri_ids' => [$s->id]]);
    }

    $a = Alumni::query()->where('santri_id', $s->id)->sole();
    expect($a->angkatan)->toBe(2026)->and($a->angkatan_ke)->toBe(28)->and($a->nama_angkatan)->toBe('Badr')->and($a->no_induk)->toBe($s->nis)->and($a->jalur[0]['jalur'])->toBe('pondok_tmi')
        ->and($akun->refresh()->hasAllRoles(['santri', 'alumni']))->toBeTrue();

    // Lulus lewat kenaikan kelas massal: otomatis menjadi alumni.
    $ta = taAktif($tmi);
    $kelas = kelasUji($tmi, $ta, '6A', 6, ['program' => ProgramTmi::Biasa]);
    $baru = santriUji($tmi, $kelas, ['nama' => 'Zaid']);
    jalankan(KenaikanKelasMassal::class, Actor::system(), ['kelas_asal_id' => $kelas->id, 'items' => [['santri_id' => $baru->id, 'aksi' => 'lulus']]]);
    expect($baru->refresh()->status)->toBe(StatusSantri::Lulus)->and(Alumni::query()->where('santri_id', $baru->id)->exists())->toBeTrue();

    // Masih punya rombel aktif → belum alumni.
    $masih = santriUji($tmi, $kelas, ['nama' => 'Masih Mondok']);
    KelasSantri::query()->create(['kelas_id' => $kelas->id, 'santri_id' => $masih->id, 'tahun_ajaran_id' => $ta->id, 'status' => StatusKelasSantri::Lulus, 'mulai' => '2025-07-01', 'selesai' => '2026-06-01']);
    expect(jalankan(KonversiAlumni::class, Actor::system(), ['santri_ids' => [$masih->id]])->data['dilewati'])->toBe(1);
});

it('mengaktifkan akun alumni tanpa mencabut peran lain, menahan kontak bentrok, dan melewati yang tanpa email', function () {
    Notification::fake();
    $lama = alumniLama();
    $ustadz = pengguna('ustadz', attributes: ['email' => 'sudah@nuqth.test']);
    $guru = alumniLama(['nama' => 'Guru Alumni', 'no_induk' => '0124', 'email' => null, 'user_id' => $ustadz->id]);
    $bentrok = alumniLama(['nama' => 'Bentrok', 'no_induk' => '0125', 'email' => 'sudah@nuqth.test']);
    $tanpa = alumniLama(['nama' => 'Tanpa Email', 'no_induk' => '0126', 'email' => null]);

    $h = jalankan(AktifkanAkunAlumni::class, Actor::system(), ['alumni_ids' => [$lama->id, $guru->id, $bentrok->id, $tanpa->id]]);
    expect($h->data)->toBe(['ditambah_peran' => ['Guru Alumni'], 'dibuat' => ['Hasan Basri'], 'bentrok' => ['Bentrok'], 'tanpa_email' => ['Tanpa Email']])
        ->and($ustadz->refresh()->hasAllRoles(['ustadz', 'alumni']))->toBeTrue()->and($bentrok->refresh()->user_id)->toBeNull();

    $user = User::query()->findOrFail($lama->refresh()->user_id);
    expect($user->hasRole('alumni'))->toBeTrue()->and($user->wajib_ganti_sandi)->toBeTrue();
    Notification::assertSentTo($user, TautanSetelUlangSandi::class);
    expect(json_encode(AuditLog::query()->latest('id')->firstOrFail()->after))->not->toContain('hasan@nuqth.test');
});

it('memberi alumni lama Portal sendiri: navigasi, pengalihan, berkas, dan isolasi antar-akun', function () {
    $a = akunAlumni();
    $b = simpanScan($a);
    $lain = akunAlumni(['nama' => 'Alumni Lain', 'no_induk' => '0999', 'email' => 'lain@nuqth.test']);
    $this->actingAs($a->user);

    $this->get('/portal')->assertOk()->assertSee('Ke-1')->assertSee('Al-Fatih')->assertSee('Tracer')->assertDontSee('href="'.route('portal.tutor').'"', false)->assertDontSee('href="'.route('portal.jadwal').'"', false);

    foreach (['jadwal', 'kehadiran', 'hafalan', 'nilai', 'tutor'] as $tutup) {
        $this->get("/portal/{$tutup}")->assertRedirect(route('portal'));
    }

    foreach (['berkas', 'ijazah', 'tracer', 'profil', 'pesan'] as $buka) {
        $this->get("/portal/{$buka}")->assertOk();
    }

    $this->get('/portal/berkas')->assertSee('Ijazah TMI 1998');
    $this->get('/portal/ijazah')->assertSee('Hubungi tata usaha')->assertDontSee('Ajukan ijazah</button>', false);
    $r = $this->get(route('portal.berkas.unduh', $b->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($r->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');

    app()->forgetInstance(KonteksPortal::class);
    $this->actingAs($lain->user)->get(route('portal.berkas.unduh', $b->id))->assertForbidden();
});

it('menyimpan tracer dari Portal hanya untuk alumni pemilik akun', function () {
    $a = akunAlumni();
    $lain = akunAlumni(['nama' => 'Alumni Lain', 'no_induk' => '0999', 'email' => 'lain@nuqth.test']);
    $milikLain = TracerStudy::query()->create(['alumni_id' => $lain->id, 'kegiatan' => 'kuliah', 'instansi' => 'UIN', 'mulai' => '2000-01-01', 'sumber' => 'admin']);
    $this->actingAs($a->user);

    $this->post('/portal/tracer', ['kegiatan' => 'bekerja', 'instansi' => 'MTs Al-Hidayah', 'kota' => 'Kediri', 'mulai' => '2005-07-01', 'alumni_id' => $lain->id])->assertRedirect(route('portal.tracer').'#riwayat');
    $t = TracerStudy::query()->where('instansi', 'MTs Al-Hidayah')->sole();
    expect($t->alumni_id)->toBe($a->id)->and($t->sumber)->toBe('portal')->and($a->refresh()->kegiatan)->toBe(KegiatanAlumni::Bekerja)->and($a->kota)->toBe('Kediri');
    $this->post("/portal/tracer/{$milikLain->id}/arsip")->assertForbidden();
    $this->post("/portal/tracer/{$t->id}/arsip")->assertRedirect();
    expect($t->refresh()->trashed())->toBeTrue()->and($milikLain->refresh()->trashed())->toBeFalse();
});

it('menampilkan transkrip di brankas santri dan wali, dan menolak akun lain', function () {
    $smp = unit('SMP', 'smp');
    $s = lulusanUji($smp, [2023 => 7, 2024 => 8, 2025 => 9], [mapelRumpun($smp, RumpunMapel::UmumTerintegrasi, 'BIN')]);
    $h = jalankan(TerbitkanTranskrip::class, Actor::system(), ['santri_id' => $s->id, 'unit_id' => $smp->id, 'jalur' => 'formal', 'tanggal_lulus' => '2026-06-20']);
    $t = Transkrip::query()->withoutGlobalScopes()->findOrFail($h->data['transkrip_id']);
    $ayah = pengguna('wali_santri');
    $wali = Wali::query()->create(['user_id' => $ayah->id, 'nama' => 'Ayah', 'hubungan' => 'ayah', 'phone' => '6281200000001']);
    $s->wali()->attach($wali->id, ['hubungan' => 'ayah', 'is_utama' => true]);

    $this->actingAs($ayah)->get('/portal/berkas')->assertOk()->assertSee($t->nomor)->assertSee('Rapor SMP');
    $this->get(route('portal.dokumen', ['transkrip', $t->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    app()->forgetInstance(KonteksPortal::class);
    $this->actingAs(akunAlumni()->user)->get(route('portal.dokumen', ['transkrip', $t->id]))->assertForbidden();
});

it('menyaring dasbor dan direktori menurut Angkatan ke- atau tahun lulus', function () {
    alumniLama(['kota' => 'Surabaya', 'kegiatan' => 'bekerja']);
    alumniLama(['nama' => 'Angkatan Dua', 'angkatan' => 1999, 'angkatan_ke' => 2, 'no_induk' => '0200', 'jalur' => [['jalur' => 'formal', 'unit' => 'SMP', 'tahun' => 1999]]]);
    $this->actingAs(admin());

    Livewire::test(DasborAlumni::class)->assertSee('Surabaya')->assertSee('Angkatan 1')->assertSee('Angkatan 2')->set('nilai', '1')->assertSee('Hasan Basri')->assertDontSee('Angkatan Dua')
        ->set('kelompok', 'angkatan')->assertSet('nilai', '')->assertSee('Lulus 1999')->set('jalur', 'formal')->assertSee('Angkatan Dua')->assertDontSee('Hasan Basri');
    Livewire::test(ManageAlumni::class)->assertCanSeeTableRecords(Alumni::query()->get())->filterTable('angkatan_ke', 2)->assertCanNotSeeTableRecords(Alumni::query()->where('angkatan_ke', 1)->get())
        ->callAction(TestAction::make('tambah')->table(), ['nama' => 'Baru Manual', 'angkatan' => 1997, 'angkatan_ke' => 1, 'no_induk' => '0300'])->assertHasNoActionErrors()
        ->callAction(TestAction::make('ekspor')->table())->assertFileDownloaded();
    expect(Alumni::query()->where('nama', 'Baru Manual')->sole()->santri_id)->toBeNull();
});

it('menerima pengajuan ijazah dari Portal wali dan menampilkan syarat yang belum selesai', function () {
    $tmi = unitTmi();
    $s = lulusanUji($tmi, [2025 => 6], [mapelRumpun($tmi, RumpunMapel::KepesantrenanTmi, 'NHW')], ProgramTmi::Intensif);
    $ayah = pengguna('wali_santri');
    $wali = Wali::query()->create(['user_id' => $ayah->id, 'nama' => 'Ayah', 'hubungan' => 'ayah', 'phone' => '6281200000002']);
    $s->wali()->attach($wali->id, ['hubungan' => 'ayah', 'is_utama' => true]);

    $this->actingAs($ayah)->get('/portal/ijazah')->assertOk()->assertSee('Ajukan ijazah</button>', false);
    $this->post('/portal/ijazah', ['catatan' => 'Mohon diproses'])->assertRedirect(route('portal.ijazah'))->assertSessionHasNoErrors();
    $p = IjazahPengajuan::query()->withoutGlobalScopes()->sole();
    expect($p->santri_id)->toBe($s->id)->and($p->asal)->toBe('portal');
    app()->forgetInstance(KonteksPortal::class);
    $this->get('/portal/ijazah')->assertOk()->assertSee('Belum')->assertDontSee('Ajukan ijazah</button>', false);
});
