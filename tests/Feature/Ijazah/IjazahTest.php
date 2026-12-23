<?php

use App\Actions\Ijazah\AjukanIjazah;
use App\Actions\Ijazah\ArsipkanIjazahUmum;
use App\Actions\Ijazah\BeriDispensasiIjazah;
use App\Actions\Ijazah\SetujuiTerbitkanIjazah;
use App\Actions\Ijazah\SimpanPengaturanIjazah;
use App\Actions\Ijazah\VerifikasiAkademikIjazah;
use App\Actions\Ijazah\VerifikasiIjazahUmum;
use App\Actions\Ijazah\VerifikasiKeuanganIjazah;
use App\Actions\Transkrip\SimpanNilaiUjianPraktik;
use App\Actions\Transkrip\SimpanNilaiUjianSekolah;
use App\Agent\Actor;
use App\Enums\Dana;
use App\Enums\JenisKelamin;
use App\Enums\ProgramTmi;
use App\Enums\RumpunMapel;
use App\Enums\StatusPengajuanIjazah;
use App\Enums\StatusTagihan;
use App\Filament\Pages\PengajuanIjazah;
use App\Filament\Pages\PengaturanIjazahPage;
use App\Filament\Resources\ArsipIjazah\Pages\ManageArsipIjazah;
use App\Models\Akun;
use App\Models\Alumni;
use App\Models\AlumniBerkas;
use App\Models\AuditLog;
use App\Models\Ijazah;
use App\Models\IjazahPengajuan;
use App\Models\KomponenUjianPraktik;
use App\Models\Mapel;
use App\Models\PengaturanIjazah;
use App\Models\Santri;
use App\Models\Tagihan;
use App\Models\Unit;
use App\Queries\Ijazah\DataIjazah;
use App\Queries\Ijazah\PeriksaClearance;
use App\Support\Dokumen\ArabPdf;
use App\Support\Dokumen\DokumenKelulusan;
use App\Support\Ijazah\OrnamenIjazah;
use App\Support\Ijazah\RedaksiIjazah;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/* Tahap 12D-2 (4/8 & 5/8): Ijazah Pondok, arsip ijazah umum, clearance, dispensasi, kode IJZ. */

beforeEach(fn () => Storage::fake('local'));

function gambarUji(string $path): string
{
    $g = imagecreatetruecolor(60, 80);
    ob_start();
    imagejpeg($g);
    Storage::disk('local')->put($path, (string) ob_get_clean());

    return $path;
}

/** Lulusan Intensif 6 semester (cepat) dengan data diri lengkap. */
function calonIjazah(Unit $tmi, array $attrs = []): Santri
{
    $s = lulusanUji($tmi, [2023 => 1, 2024 => 3, 2025 => 6], [mapelRumpun($tmi, RumpunMapel::KepesantrenanTmi, 'NHW')], ProgramTmi::Intensif, null, fn (): float => 86.0);
    $s->forceFill(['foto' => gambarUji('foto/uji.jpg'), ...$attrs])->save();

    return $s;
}

function lembagaSiap(Unit $u): void
{
    jalankan(SimpanPengaturanIjazah::class, Actor::system(), [
        'unit_id' => $u->id, 'ornamen_unggah' => gambarUji(OrnamenIjazah::UNGGAHAN.'/ornamen.jpg'), 'nomor_sk' => '04/SKL/2026', 'nama_arab' => 'معهد النبأ', 'kota_arab' => 'بونوروغو',
        'kode_serial' => 'PPDN/04/RG', 'direktur_nama' => 'كياهي عمر', 'kepala_nama' => 'الأستاذ حسين',
    ]);
}

function tunggak(Santri $s, Unit $u, int $jumlah = 1_500_000): Tagihan
{
    if (Akun::query()->doesntExist()) {
        coaUji();
    }

    return Tagihan::query()->create(['nomor' => 'TG-'.uniqid(), 'unit_id' => $u->id, 'santri_id' => $s->id, 'tagihan_jenis_id' => jenisTagihanUji($u)->id, 'periode' => '2026-06', 'dana' => Dana::TanpaPembatasan,
        'jumlah' => $jumlah, 'diskon' => 0, 'terbayar' => 0, 'tanggal' => '2026-06-01', 'jatuh_tempo' => '2026-06-10', 'status' => StatusTagihan::Belum]);
}

const ARAB_UJI = ['nama_ayah_arab' => 'عبد الله', 'tempat_lahir_arab' => 'بوغور'];

function ajukanUji(Santri $s, ?Actor $oleh = null): IjazahPengajuan
{
    return IjazahPengajuan::query()->withoutGlobalScopes()->findOrFail(jalankan(AjukanIjazah::class, $oleh ?? Actor::system(), ['santri_id' => $s->id])->data['pengajuan_id']);
}

it('menerbitkan ijazah pondok bertahap dengan Serial No unik, kode IJZ., dan satu halaman', function () {
    $tmi = unit('TMI', 'tmi');
    lembagaSiap($tmi);
    $s = calonIjazah($tmi);
    $p = ajukanUji($s);
    expect(fn () => ajukanUji($s))->toThrow(ValidationException::class)
        ->and(fn () => jalankan(SetujuiTerbitkanIjazah::class, Actor::system(), ['pengajuan_id' => $p->id]))->toThrow(ValidationException::class);

    jalankan(VerifikasiKeuanganIjazah::class, Actor::system(), ['pengajuan_id' => $p->id]);
    expect($p->refresh()->status)->toBe(StatusPengajuanIjazah::Diajukan);
    jalankan(VerifikasiAkademikIjazah::class, Actor::system(), ['pengajuan_id' => $p->id, ...ARAB_UJI]);
    expect($p->refresh()->status)->toBe(StatusPengajuanIjazah::Terverifikasi);
    jalankan(SetujuiTerbitkanIjazah::class, Actor::system(), ['pengajuan_id' => $p->id]);

    $i = Ijazah::query()->withoutGlobalScopes()->firstOrFail();
    expect($p->refresh()->status)->toBe(StatusPengajuanIjazah::Terbit)->and($i->serial_no)->toBe('PPDN/04/RG/2606001')
        ->and($i->verifikasi->kode)->toStartWith('IJZ.')->and($i->data['hasil'])->toBe('٨٫٦')->and($i->data['nama_ayah'])->toBe('عبد الله')
        ->and(halamanPdf(app(DokumenKelulusan::class)->ijazah($i)))->toBe(1);

    $publik = $this->get($i->verifikasi->url())->assertOk()->assertDontSee($s->nama)->assertDontSee('عبد الله');
    expect($publik->getContent())->not->toContain((string) $s->nisn)
        // Kode dan sidik QR acak bisa kebetulan memuat "86"; buang dulu supaya yang diperiksa hanya nilainya.
        ->and(preg_replace('/[0-9a-f]{6,}/', '', strip_tags((string) $publik->getContent())))->not->toContain('86');

    // Terbit = selesai: tidak bisa diajukan atau disetujui lagi.
    expect(fn () => ajukanUji($s))->toThrow(ValidationException::class);
});

it('menahan ijazah karena tunggakan, membukanya lewat dispensasi, dan menahannya lagi bila tunggakan bertambah', function () {
    $tmi = unit('TMI', 'tmi');
    lembagaSiap($tmi);
    $s = calonIjazah($tmi);
    tunggak($s, unit('SMK', 'smk')); // unit lain tetap dihitung
    $p = ajukanUji($s);
    jalankan(VerifikasiAkademikIjazah::class, Actor::system(), ['pengajuan_id' => $p->id, ...ARAB_UJI]);
    $keuangan = fn () => jalankan(VerifikasiKeuanganIjazah::class, Actor::system(), ['pengajuan_id' => $p->id]);
    $dispensasi = fn (string $alasan = 'Yatim, keputusan rapat pimpinan', string $syarat = 'tunggakan') => jalankan(BeriDispensasiIjazah::class, pengguna('mudir'), ['pengajuan_id' => $p->id, 'syarat' => $syarat, 'alasan' => $alasan]);

    expect($keuangan)->toThrow(ValidationException::class)
        ->and(fn () => $dispensasi('pendek'))->toThrow(ValidationException::class)
        ->and(fn () => $dispensasi(syarat: 'akademik'))->toThrow(ValidationException::class)
        ->and(fn () => jalankan(BeriDispensasiIjazah::class, pengguna('admin_unit', [$tmi]), ['pengajuan_id' => $p->id, 'syarat' => 'tunggakan', 'alasan' => 'Alasan yang cukup panjang']))->toThrow(AuthorizationException::class);

    $dispensasi();
    $audit = AuditLog::query()->where('action', 'ijazah.beri_dispensasi_ijazah')->latest('id')->firstOrFail();
    expect(json_encode($audit->after))->toContain('Yatim')->toContain('1500000');
    $keuangan();
    expect($p->refresh()->status)->toBe(StatusPengajuanIjazah::Terverifikasi);

    $baru = tunggak($s, $tmi, 250_000);
    expect(fn () => jalankan(SetujuiTerbitkanIjazah::class, Actor::system(), ['pengajuan_id' => $p->id]))->toThrow(ValidationException::class);
    $baru->delete();
    jalankan(SetujuiTerbitkanIjazah::class, Actor::system(), ['pengajuan_id' => $p->id]);
    expect($p->refresh()->status)->toBe(StatusPengajuanIjazah::Terbit)->and(Tagihan::query()->withoutGlobalScopes(['unit'])->sum('jumlah'))->toEqual(1_500_000);
});

it('menolak pengaju yang menyetujui sendiri, lembaga tanpa ornamen, dan santri yang belum lulus', function () {
    $tmi = unit('TMI', 'tmi');
    $s = calonIjazah($tmi);
    $mudir = pengguna('mudir');
    $p = ajukanUji($s);
    $p->forceFill(['diajukan_oleh' => $mudir->id])->save();
    jalankan(VerifikasiKeuanganIjazah::class, Actor::system(), ['pengajuan_id' => $p->id]);
    jalankan(VerifikasiAkademikIjazah::class, Actor::system(), ['pengajuan_id' => $p->id, ...ARAB_UJI]);

    try {
        jalankan(SetujuiTerbitkanIjazah::class, $mudir, ['pengajuan_id' => $p->id]);
        $this->fail('Pengaju menyetujui sendiri.');
    } catch (ValidationException $e) {
        expect($e->getMessage())->toContain('Pengaju tidak boleh');
    }

    try {
        jalankan(SetujuiTerbitkanIjazah::class, pengguna('mudir'), ['pengajuan_id' => $p->id]);
        $this->fail('Terbit tanpa ornamen lembaga.');
    } catch (ValidationException $e) {
        expect($e->getMessage())->toContain('ornamen resmi');
    }

    expect(fn () => ajukanUji(santriUji($tmi, null, ['nama' => 'Belum Lulus'])))->toThrow(ValidationException::class);
});

it('memakai redaksi Arab sesuai jenis kelamin dan menjaga urutan angka desimal Arab', function () {
    $l = RedaksiIjazah::untuk(JenisKelamin::L);
    $p = RedaksiIjazah::untuk(JenisKelamin::P, 'التدريس في المدارس');
    expect([$l['penerima'], $l['anak'], $l['lahir'], $l['foto']])->toBe(['منحنا الطالب', 'بن', 'المولود', 'صورة صاحب الشهادة'])
        ->and([$p['penerima'], $p['anak'], $p['lahir'], $p['foto']])->toBe(['منحنا الطالبة', 'بنت', 'المولودة', 'صورة صاحبة الشهادة'])
        ->and($l['lulus'])->toContain('لنجاحه ')->and($p['lulus'])->toContain('لنجاحها ')
        ->and($l['hak'])->toStartWith('وهو بذلك يستحق')->and($p['hak'])->toBe('وهي بذلك تستحق التدريس في المدارس')
        ->and(ArabPdf::visual('٨٫٦'))->toBe('٨٫٦'); // dulu terbalik menjadi ٦٫٨

    $u = unit('TMI', 'tmi');
    $atur = PengaturanIjazah::untukUnit($u->id);
    expect(halamanPdf(app(DokumenKelulusan::class)->pratinjauIjazah(app(DataIjazah::class)->contoh($u, $atur, JenisKelamin::P), $atur)))->toBe(1);
});

it('mengarsipkan dan memverifikasi ijazah umum privat, termasuk milik alumni tanpa data santri', function () {
    $smp = unit('SMP', 'smp');
    $alumni = Alumni::query()->create(['nama' => 'Hasan Basri', 'angkatan' => 1998, 'unit_id' => $smp->id]);
    Storage::disk('local')->put('alumni-berkas/scan.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");
    Storage::disk('local')->put('alumni-berkas/palsu.pdf', '<?php echo 1;');
    $isi = ['alumni_id' => $alumni->id, 'unit_id' => $smp->id, 'serial_no' => 'DN-01/D-SMP/0001', 'tanggal_lulus' => '1998-06-10'];

    foreach (['alumni-berkas/palsu.pdf', '../.env', 'foto/scan.pdf'] as $buruk) {
        expect(fn () => jalankan(ArsipkanIjazahUmum::class, Actor::system(), [...$isi, 'berkas_path' => $buruk]))->toThrow(ValidationException::class);
    }

    $h = jalankan(ArsipkanIjazahUmum::class, Actor::system(), [...$isi, 'berkas_path' => 'alumni-berkas/scan.pdf', 'nama_asli' => 'ijazah.pdf']);
    $i = Ijazah::query()->withoutGlobalScopes()->findOrFail($h->data['ijazah_id']);
    expect($i->diverifikasi_pada)->toBeNull()->and($i->dokumen_verifikasi_id)->toBeNull();

    jalankan(VerifikasiIjazahUmum::class, Actor::system(), ['ijazah_id' => $i->id, 'serial_no' => 'DN-01/D-SMP/0002', 'tanggal_lulus' => '1998-06-10']);
    expect($i->refresh()->verifikasi->kode)->toStartWith('IJZ.')->and($i->serial_no)->toEndWith('0002');
    $this->get($i->verifikasi->url())->assertOk()->assertDontSee('Hasan Basri');
    expect(fn () => jalankan(ArsipkanIjazahUmum::class, Actor::system(), [...$isi, 'berkas_path' => 'alumni-berkas/scan.pdf']))->toThrow(ValidationException::class);

    $url = route('filament.admin.ijazah.berkas', ['berkas' => AlumniBerkas::query()->firstOrFail()->id]);
    $this->actingAs(pengguna('admin_unit', [unit('SMK', 'smk')]))->get($url)->assertForbidden();
    $r = $this->actingAs(pengguna('admin_unit', [$smp]))->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($r->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
});

it('membuka layar pengajuan, pengaturan, dan arsip sesuai izin', function () {
    $tmi = unit('TMI', 'tmi');
    $s = calonIjazah($tmi);
    tunggak($s, $tmi);
    $p = ajukanUji($s);

    $this->actingAs(pengguna('mudir'));
    Livewire::test(PengajuanIjazah::class)->assertSee($s->nama)->call('buka', $p->id)->assertSee('Tertahan')->assertSee('Rp')
        ->callAction([['name' => 'dispensasi', 'arguments' => ['syarat' => 'tunggakan']]], ['alasan' => 'Keputusan rapat pimpinan'])->assertHasNoActionErrors()
        ->assertSee('Keputusan rapat pimpinan');
    expect($p->clearance()->where('syarat', 'tunggakan')->firstOrFail()->lolos())->toBeTrue()
        ->and(PengaturanIjazahPage::canAccess())->toBeFalse();
    $this->get(route('filament.admin.ijazah.pratinjau', ['pengajuan' => $p->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $this->actingAs(pengguna('admin_unit', [$tmi]));
    Livewire::test(PengaturanIjazahPage::class)->assertSee('ornamen')->fillForm(['kode_serial' => 'PPDN/04/RG', 'kota_arab' => 'بونوروغو'])->call('simpan')->assertHasNoFormErrors();
    expect(PengaturanIjazah::untukUnit($tmi->id)->kode_serial)->toBe('PPDN/04/RG');
    Livewire::test(ManageArsipIjazah::class)->assertOk()->assertSee('Arsipkan ijazah umum');

    $this->actingAs(pengguna('admin_unit', [unit('SMK', 'smk')]))->get(route('filament.admin.ijazah.pratinjau', ['pengajuan' => $p->id]))->assertForbidden();
});

/* Ujian Niha'i & Ujian Praktik (D-186, D-187). */

it('menahan ijazah sampai Niha\'i dan praktik wajib tuntas, lalu memakai kumulatif baru', function () {
    $tmi = unit('TMI', 'tmi');
    lembagaSiap($tmi);
    $s = calonIjazah($tmi);
    $mapel = Mapel::query()->where('unit_id', $tmi->id)->firstOrFail();
    $kelas = kelasAkhirUji($s, [$mapel]);
    $k = komponenPraktikUji($tmi, ['AMT' => [], 'KHT' => ['wajib_lulus' => false]]);
    $p = ajukanUji($s);
    $akademik = fn (): array => app(PeriksaClearance::class)->untuk($s, $tmi)['akademik'];
    $atur = fn (array $a) => jalankan(SimpanPengaturanIjazah::class, Actor::system(), ['unit_id' => $tmi->id, ...$a]);
    $praktik = fn (mixed $n) => jalankan(SimpanNilaiUjianPraktik::class, Actor::system(), ['kelas_id' => $kelas->id, 'nilai' => [['santri_id' => $s->id, 'komponen_id' => $k['AMT'], 'nilai' => $n]]]);
    $nihai = fn (mixed $n) => jalankan(SimpanNilaiUjianSekolah::class, Actor::system(), ['kelas_id' => $kelas->id, 'mapel_id' => $mapel->id, 'nilai' => [['santri_id' => $s->id, 'nilai' => $n]]]);

    expect($akademik()['terpenuhi'])->toBeTrue(); // bawaan: tidak diperiksa

    $atur(['wajib_praktik' => true]);
    expect($akademik()['rincian'])->toBe(['Praktik Praktik AMT: belum ada nilai.'])
        ->and(fn () => jalankan(VerifikasiAkademikIjazah::class, Actor::system(), ['pengajuan_id' => $p->id, ...ARAB_UJI]))->toThrow(ValidationException::class);
    $praktik(69.5);
    expect($akademik()['rincian'])->toBe(['Praktik Praktik AMT: 69,50 di bawah KKM 70.']);
    $praktik(96);
    expect($akademik()['terpenuhi'])->toBeTrue();

    $atur(['wajib_nihai' => true]);
    expect($akademik()['rincian'])->toBe(["Nilai Ujian Niha'i belum diisi."]);
    $nihai($mapel->kkm - 1);
    expect($akademik()['terpenuhi'])->toBeFalse();
    $nihai(86);
    expect($akademik()['terpenuhi'])->toBeTrue();

    jalankan(VerifikasiKeuanganIjazah::class, Actor::system(), ['pengajuan_id' => $p->id]);
    jalankan(VerifikasiAkademikIjazah::class, Actor::system(), ['pengajuan_id' => $p->id, ...ARAB_UJI]);
    jalankan(SetujuiTerbitkanIjazah::class, Actor::system(), ['pengajuan_id' => $p->id]);
    expect(Ijazah::query()->withoutGlobalScopes()->sole()->data['hasil'])->toBe('٩٫١'); // (86 + 96) / 2 = 91
});

it('menahan santri yang belum bernilai Niha\'i pada mapel yang diujikan di rombelnya', function () {
    $tmi = unit('TMI', 'tmi');
    $s = calonIjazah($tmi);
    $mapel = Mapel::query()->where('unit_id', $tmi->id)->firstOrFail();
    $teman = lulusanUji($tmi, [2025 => 6], [$mapel], ProgramTmi::Intensif, santriUji($tmi, null, ['nama' => 'Zaid']));
    $kelas = kelasAkhirUji($s, [$mapel]);
    jalankan(SimpanPengaturanIjazah::class, Actor::system(), ['unit_id' => $tmi->id, 'wajib_nihai' => true]);
    jalankan(SimpanNilaiUjianSekolah::class, Actor::system(), ['kelas_id' => $kelas->id, 'mapel_id' => $mapel->id, 'nilai' => [['santri_id' => $teman->id, 'nilai' => 90]]]);

    expect(app(PeriksaClearance::class)->untuk($s, $tmi)['akademik']['rincian'])->toBe(["Niha'i {$mapel->nama}: belum ada nilai."]);
});

it('memperbarui komponen praktik lewat id tanpa membuat duplikat', function () {
    $tmi = unit('TMI', 'tmi');
    $k = komponenPraktikUji($tmi, ['AMT' => [], 'KHT' => []]);
    $this->actingAs(pengguna('admin_unit', [$tmi]));

    $layar = Livewire::test(PengaturanIjazahPage::class);
    $baris = $layar->get('data.komponen');
    [$satu, $dua] = array_keys($baris);
    // Bertukar kode, ganti nama & KKM, nonaktifkan, dan balik urutan sekaligus.
    $baris[$satu] = [...$baris[$satu], 'kode' => 'KHT', 'nama_id' => 'Khithabah', 'kkm' => 75];
    $baris[$dua] = [...$baris[$dua], 'kode' => 'AMT', 'aktif' => false];
    $layar->set('data.komponen', [$dua => $baris[$dua], $satu => $baris[$satu]])->call('simpan')->assertHasNoErrors();

    expect(KomponenUjianPraktik::query()->count())->toBe(2)
        ->and(KomponenUjianPraktik::query()->findOrFail($k['AMT'])->only(['kode', 'nama_id', 'kkm', 'urutan', 'aktif']))->toBe(['kode' => 'KHT', 'nama_id' => 'Khithabah', 'kkm' => 75, 'urutan' => 2, 'aktif' => true])
        ->and(KomponenUjianPraktik::query()->findOrFail($k['KHT'])->only(['kode', 'urutan', 'aktif']))->toBe(['kode' => 'AMT', 'urutan' => 1, 'aktif' => false])
        // Baris tanpa id dengan kode terpakai ditolak, bukan digandakan.
        ->and(fn () => komponenPraktikUji($tmi, ['AMT' => []]))->toThrow(ValidationException::class);
});
