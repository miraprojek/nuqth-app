<?php

use App\Actions\Asrama\BuatGedungAsrama;
use App\Actions\Asrama\BuatKamar;
use App\Actions\Spmb\AturSandiDariTautan;
use App\Actions\Spmb\CatatNilaiTesSpmb;
use App\Actions\Spmb\DaftarSpmb;
use App\Actions\Spmb\DaftarUlangSpmb;
use App\Actions\Spmb\SimpanGelombang;
use App\Actions\Spmb\SimpanJalur;
use App\Actions\Spmb\TetapkanKelulusanSpmb;
use App\Actions\Spmb\VerifikasiDokumenSpmb;
use App\Actions\Spmb\VerifikasiPendaftar;
use App\Agent\Actor;
use App\Checkers\PenandaKerja;
use App\Enums\KategoriTagihan;
use App\Enums\StatusPendaftar;
use App\Enums\StatusSantri;
use App\Filament\Resources\SpmbPendaftar\Pages\ManageSpmbPendaftar;
use App\Models\KamarPenghuni;
use App\Models\NotifikasiOutbox;
use App\Models\Santri;
use App\Models\SpmbDokumen;
use App\Models\SpmbGelombang;
use App\Models\SpmbPendaftar;
use App\Models\Tagihan;
use App\Models\TautanSandi;
use App\Models\User;
use App\Models\Wali;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/*
 * SPMB end-to-end (SPEC §6.2, §17 Fase 10): formulir publik + CAPTCHA + berkas privat → verifikasi → nilai →
 * kelulusan sesuai kuota → daftar ulang menjadi santri aktif (wali, akun, kelas, kamar, tagihan, tautan sandi).
 */

beforeEach(function () {
    hariUji('2026-12-14 08:00:00');
    Storage::fake('local');
});

/** Jalur reguler (akta & KK wajib) + gelombang terbuka dengan 2 komponen tes. */
function gelombangSpmbUji(array $ubah = []): SpmbGelombang
{
    $unit = unit();
    taAktif($unit);
    $jalur = (int) jalankan(SimpanJalur::class, admin(), ['kode' => 'REG', 'nama' => 'Reguler', 'dokumen_wajib' => ['akta', 'kk']])->data['id'];
    $id = (int) jalankan(SimpanGelombang::class, admin(), [
        'unit_id' => $unit->id, 'nama' => 'Gelombang 1', 'buka' => '2026-12-01', 'tutup' => '2027-01-31', 'pengumuman_pada' => '2027-02-10',
        'kuota' => 10, 'jalur' => [['spmb_jalur_id' => $jalur, 'kuota' => 1]],
        'komponen' => [['kode' => 'quran', 'nama' => 'Tes Al-Qur\'an', 'bobot' => 60, 'nilai_minimal' => 50], ['kode' => 'wawancara', 'nama' => 'Wawancara', 'bobot' => 40]],
        ...$ubah,
    ])->data['id'];

    return SpmbGelombang::query()->with(['jalur', 'komponen'])->findOrFail($id);
}

/** Berkas sementara di disk privat seperti yang ditaruh controller publik. */
function berkasMasukUji(string $ext = 'pdf'): string
{
    $path = 'spmb/masuk/'.Str::random(40).'.'.$ext;
    Storage::disk('local')->put($path, $ext === 'pdf' ? "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF" : base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

    return $path;
}

/** Pendaftar lewat Action publik. */
function pendaftarUji(SpmbGelombang $g, string $nama, string $lahir = '2014-05-01', string $hp = '081234567801'): SpmbPendaftar
{
    $hasil = jalankan(DaftarSpmb::class, Actor::publik(), [
        'spmb_gelombang_id' => $g->id, 'spmb_jalur_id' => $g->jalur->first()->id, 'tipe_asrama' => 'mukim', 'nama' => $nama, 'jk' => 'L',
        'tanggal_lahir' => $lahir, 'wali_nama' => "Wali {$nama}", 'wali_hubungan' => 'ayah', 'wali_phone' => $hp, 'setuju' => '1',
        'berkas' => ['akta' => berkasMasukUji(), 'kk' => berkasMasukUji('png')],
    ]);

    return SpmbPendaftar::query()->findOrFail($hasil->data['id']);
}

function sahkanDanVerifikasi(SpmbPendaftar $p, User $panitia): void
{
    $p->dokumen->each(fn (SpmbDokumen $d) => jalankan(VerifikasiDokumenSpmb::class, $panitia, ['spmb_dokumen_id' => $d->id, 'status' => 'sah']));
    jalankan(VerifikasiPendaftar::class, $panitia, ['spmb_pendaftar_id' => $p->id, 'keputusan' => 'terverifikasi']);
}

function nilaiUji(SpmbPendaftar $p, User $panitia, float $quran, float $wawancara): void
{
    $k = $p->gelombang->komponen->keyBy('kode');
    jalankan(CatatNilaiTesSpmb::class, $panitia, ['spmb_pendaftar_id' => $p->id, 'nilai' => [$k['quran']->id => $quran, $k['wawancara']->id => $wawancara]]);
}

it('formulir publik: CAPTCHA wajib, berkas tersimpan privat, bukti bertanda tangan & cek status', function () {
    $g = gelombangSpmbUji();
    $isian = [
        'spmb_gelombang_id' => $g->id, 'spmb_jalur_id' => $g->jalur->first()->id, 'tipe_asrama' => 'mukim', 'nama' => 'Muhammad Faris',
        'jk' => 'L', 'tanggal_lahir' => '2014-03-09', 'nik' => '3201010903140001', 'wali_nama' => 'Abdullah', 'wali_hubungan' => 'ayah',
        'wali_phone' => '0812-3456-7890', 'setuju' => '1',
    ];
    $berkas = fn (): array => ['akta' => UploadedFile::fake()->create('akta.pdf', 120, 'application/pdf'), 'kk' => UploadedFile::fake()->image('kk.jpg')];

    $this->get('/daftar')->assertOk()->assertSee('Gelombang 1')->assertSee('Verifikasi: Berapa')->assertSee('Reguler');

    // CAPTCHA salah → ditolak, tidak ada pendaftar & tidak ada berkas tertinggal.
    $this->post('/daftar', [...$isian, 'berkas' => $berkas(), 'captcha_jawaban' => '999'])->assertSessionHasErrors('captcha');
    expect(SpmbPendaftar::query()->count())->toBe(0);

    $this->get('/daftar');
    $res = $this->post('/daftar', [...$isian, 'berkas' => $berkas(), 'captcha_jawaban' => (string) session('captcha.spmb.jawaban')]);
    $p = SpmbPendaftar::query()->sole();
    $res->assertRedirect($p->urlBukti());

    expect($p->nomor)->toBe('SPMB-2026-00001')
        ->and($p->status)->toBe(StatusPendaftar::Baru)
        ->and($p->wali_phone)->toBe('6281234567890')
        ->and($p->nik_akhir)->toBe('0001')
        ->and($p->getRawOriginal('nik'))->not->toContain('3201010903140001')
        ->and($p->dokumen)->toHaveCount(2)
        ->and(Storage::disk('local')->files('spmb/masuk'))->toBe([]);
    $p->dokumen->each(fn (SpmbDokumen $d) => Storage::disk('local')->assertExists($d->path));
    expect(Storage::disk('local')->allFiles("spmb/{$p->id}"))->toHaveCount(2);

    // Bukti: hanya lewat URL bertanda tangan; NIK lengkap tidak pernah tampil.
    $this->get('/daftar/bukti/'.$p->nomor)->assertForbidden();
    $this->get($p->urlBukti())->assertOk()->assertSee($p->nomor)->assertSee('Muhammad Faris')->assertDontSee('3201010903140001');
    $pdf = $this->get(URL::temporarySignedRoute('spmb.bukti.pdf', now()->addHour(), ['nomor' => $p->nomor]));
    $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');

    // Cek status: tanggal lahir salah ditolak, benar menampilkan linimasa.
    $this->post('/daftar/status', ['nomor' => $p->nomor, 'tanggal_lahir' => '2014-03-10'])->assertSessionHasErrors('nomor');
    $this->post('/daftar/status', ['nomor' => strtolower($p->nomor), 'tanggal_lahir' => '2014-03-09'])->assertRedirect(route('spmb.status'));
    $this->get('/daftar/status')->assertOk()->assertSee('Muhammad Faris')->assertSee('Berkas sedang diperiksa')->assertSee('Akta kelahiran');

    // Berkas panitia: hanya URL bertanda tangan + izin SPMB.
    $d = $p->dokumen->first();
    $this->get($d->urlSementara())->assertForbidden();
    masukSebagai(pengguna('admin_unit', [$p->unit_id]));
    $this->get($d->urlSementara())->assertOk();
    $this->get(route('spmb.berkas', ['dokumen' => $d->id]))->assertForbidden();
    $this->assertDatabaseHas('audit_logs', ['action' => 'spmb.daftar_spmb']);
});

it('menolak gelombang tutup, berkas wajib kurang, dan pendaftaran ganda', function () {
    $g = gelombangSpmbUji();
    pendaftarUji($g, 'Ahmad Zaki');

    expect(fn () => pendaftarUji($g, 'Ahmad Zaki'))->toThrow(ValidationException::class);

    $tanpaKk = fn () => jalankan(DaftarSpmb::class, Actor::publik(), [
        'spmb_gelombang_id' => $g->id, 'spmb_jalur_id' => $g->jalur->first()->id, 'tipe_asrama' => 'mukim', 'nama' => 'Bilal', 'jk' => 'L',
        'tanggal_lahir' => '2014-01-01', 'wali_nama' => 'Wali Bilal', 'wali_hubungan' => 'ayah', 'wali_phone' => '081234567811', 'setuju' => '1',
        'berkas' => ['akta' => berkasMasukUji()],
    ]);
    expect($tanpaKk)->toThrow(ValidationException::class);

    hariUji('2027-02-05 08:00:00');
    expect(fn () => pendaftarUji($g, 'Umar Telat', '2014-02-02', '081234567812'))->toThrow(ValidationException::class);
    $this->get('/daftar')->assertOk()->assertSee('Pendaftaran sedang tidak dibuka');
});

it('alur lengkap: verifikasi, nilai, kelulusan sesuai kuota, daftar ulang menjadi santri aktif', function () {
    $g = gelombangSpmbUji(['tagihan_jenis_id' => null]);
    coaUji();
    $jenis = jenisTagihanUji(null, 'DU', 2500000, kategori: KategoriTagihan::DaftarUlang, periodik: 'sekali');
    jalankan(SimpanGelombang::class, admin(), [
        'spmb_gelombang_id' => $g->id, 'unit_id' => $g->unit_id, 'nama' => $g->nama, 'buka' => '2026-12-01', 'tutup' => '2027-01-31', 'kuota' => 10,
        'tagihan_jenis_id' => $jenis->id, 'biaya_daftar_ulang' => 2750000,
        'jalur' => [['spmb_jalur_id' => $g->jalur->first()->id, 'kuota' => 1]],
        'komponen' => $g->komponen->map->only(['kode', 'nama', 'bobot', 'nilai_minimal'])->all(),
    ]);
    $g->refresh();
    $panitia = pengguna('admin_unit', [$g->unit_id]);
    $kelas = kelasUji($g->unit);
    $gedung = (int) jalankan(BuatGedungAsrama::class, admin(), ['unit_id' => $g->unit_id, 'nama' => 'Al-Fatih', 'jk' => 'L'])->data['id'];
    $kamar = (int) jalankan(BuatKamar::class, admin(), ['asrama_gedung_id' => $gedung, 'nama' => 'A1', 'kapasitas' => 4])->data['id'];

    $a = pendaftarUji($g, 'Ahmad Zaki', '2014-05-01', '081234567801');
    $b = pendaftarUji($g, 'Bilal Hakim', '2014-06-01', '081234567802');
    $c = pendaftarUji($g, 'Umar Faruq', '2014-07-01', '081234567803');

    // Checker SPMB muncul untuk panitia dengan 3 pendaftar baru.
    $penanda = app(PenandaKerja::class);
    expect($penanda->jumlah(Actor::fromUser($panitia), 'spmb_pendaftar'))->toBe(3);

    // Terverifikasi ditolak bila berkas wajib belum sah; perbaikan → unggah ulang → kembali baru.
    expect(fn () => jalankan(VerifikasiPendaftar::class, $panitia, ['spmb_pendaftar_id' => $a->id, 'keputusan' => 'terverifikasi']))->toThrow(ValidationException::class);
    $kkC = $c->dokumen->firstWhere('jenis', 'kk');
    jalankan(VerifikasiDokumenSpmb::class, $panitia, ['spmb_dokumen_id' => $kkC->id, 'status' => 'perbaiki', 'catatan' => 'Foto buram']);
    jalankan(VerifikasiPendaftar::class, $panitia, ['spmb_pendaftar_id' => $c->id, 'keputusan' => 'perbaikan', 'catatan' => 'Ganti foto KK yang terbaca jelas.']);
    $this->post('/daftar/status', ['nomor' => $c->nomor, 'tanggal_lahir' => '2014-07-01']);
    $this->get('/daftar/status')->assertSee('Perlu perbaikan')->assertSee('Foto buram');
    $this->post('/daftar/status/berkas', ['jenis' => 'kk', 'berkas' => UploadedFile::fake()->image('kk-baru.png')])->assertRedirect(route('spmb.status'));
    expect($c->fresh()->status)->toBe(StatusPendaftar::Baru)
        ->and(SpmbDokumen::withTrashed()->where('spmb_pendaftar_id', $c->id)->where('jenis', 'kk')->count())->toBe(2);

    foreach ([$a, $b, $c] as $p) {
        sahkanDanVerifikasi($p->fresh(['dokumen']), $panitia);
    }
    expect($penanda->jumlah(Actor::fromUser($panitia), 'spmb_pendaftar'))->toBe(0);

    // Nilai: akhir = Σ nilai × bobot / 100. C di bawah minimal Qur'an.
    nilaiUji($a->fresh(), $panitia, 90, 80);   // 86
    nilaiUji($b->fresh(), $panitia, 70, 90);   // 78
    nilaiUji($c->fresh(), $panitia, 40, 100);  // 64, gagal minimal
    expect((float) $a->fresh()->nilai_akhir)->toBe(86.0);

    // Kuota jalur 1: A diterima, B cadangan, C ditolak (di bawah minimal).
    jalankan(TetapkanKelulusanSpmb::class, $panitia, ['spmb_gelombang_id' => $g->id, 'cadangan' => 2]);
    expect($a->fresh()->status)->toBe(StatusPendaftar::Diterima)
        ->and($a->fresh()->peringkat)->toBe(1)
        ->and($b->fresh()->status)->toBe(StatusPendaftar::Cadangan)
        ->and($c->fresh()->status)->toBe(StatusPendaftar::Ditolak)
        ->and(NotifikasiOutbox::query()->where('jenis', 'psb_diterima')->where('tujuan', '6281234567801')->exists())->toBeTrue()
        ->and(NotifikasiOutbox::query()->where('jenis', 'psb_diterima')->count())->toBe(1);

    // Cadangan dinaikkan manual menjadi diterima.
    jalankan(TetapkanKelulusanSpmb::class, $panitia, ['spmb_pendaftar_ids' => [$b->id], 'hasil' => 'diterima']);
    expect($b->fresh()->status)->toBe(StatusPendaftar::Diterima);

    // Daftar ulang A: santri aktif + kelas + kamar + wali + akun + tagihan + tautan sandi.
    $r = jalankan(DaftarUlangSpmb::class, $panitia, ['spmb_pendaftar_id' => $a->id, 'kelas_id' => $kelas->id, 'kamar_id' => $kamar]);
    $a->refresh();
    $santri = Santri::query()->findOrFail($r->data['santri_id']);
    expect($a->status)->toBe(StatusPendaftar::MenjadiSantri)
        ->and($santri->status)->toBe(StatusSantri::Aktif)
        ->and($santri->nama)->toBe('Ahmad Zaki')
        ->and($santri->kelas_id)->toBe($kelas->id)
        ->and(KamarPenghuni::query()->where('santri_id', $santri->id)->whereNull('selesai')->value('kamar_id'))->toBe($kamar)
        ->and($santri->user_id)->not->toBeNull()
        ->and(User::query()->find($santri->user_id)?->hasRole('santri'))->toBeTrue();

    $wali = Wali::query()->findOrFail($a->wali_id);
    expect($wali->phone)->toBe('6281234567801')
        ->and($santri->wali()->wherePivot('is_utama', true)->pluck('wali.id')->all())->toBe([$wali->id])
        ->and(User::query()->find($wali->user_id)?->hasRole('wali_santri'))->toBeTrue();

    $tagihan = Tagihan::query()->findOrFail($a->tagihan_id);
    expect($tagihan->jumlah)->toBe(2750000)->and($tagihan->santri_id)->toBe($santri->id)->and(jurnalSemuaSeimbang())->toBeTrue();

    // Hasil Action tidak memuat token/sandi; tautan hanya dikirim lewat outbox WA.
    expect(json_encode($r->data))->not->toContain('/sandi/atur/');
    $pesan = NotifikasiOutbox::query()->where('jenis', 'akun_portal')->where('tujuan', '6281234567801')->get();
    expect($pesan)->toHaveCount(2);
    preg_match('#/sandi/atur/([A-Za-z0-9]{48})#', (string) $pesan->first()->isi, $cocok);
    $token = $cocok[1];
    expect(DB::table('audit_logs')->where('after', 'like', '%'.$token.'%')->exists())->toBeFalse();

    // Tautan sandi sekali pakai.
    $this->get('/sandi/atur/'.$token)->assertOk()->assertSee('Sandi baru');
    $this->post('/sandi/atur/'.$token, ['password' => 'Sandi-Baru-2027', 'password_confirmation' => 'Sandi-Baru-2027'])->assertRedirect(route('filament.admin.auth.login'));
    $pemilik = TautanSandi::query()->whereNotNull('dipakai_pada')->sole()->user;
    expect(Hash::check('Sandi-Baru-2027', $pemilik->password))->toBeTrue();
    $this->get('/sandi/atur/'.$token)->assertOk()->assertSee('Tautan tidak berlaku');
    expect(fn () => jalankan(AturSandiDariTautan::class, Actor::publik(), ['token' => $token, 'password' => 'Lain-Lagi-2027', 'password_confirmation' => 'Lain-Lagi-2027']))
        ->toThrow(ValidationException::class);

    // Tidak bisa daftar ulang dua kali; status publik menampilkan selesai.
    expect(fn () => jalankan(DaftarUlangSpmb::class, $panitia, ['spmb_pendaftar_id' => $a->id]))->toThrow(ValidationException::class);
    $this->post('/daftar/status/keluar');
    $this->post('/daftar/status', ['nomor' => $a->nomor, 'tanggal_lahir' => '2014-05-01']);
    $this->get('/daftar/status')->assertSee('Daftar ulang selesai');
    $this->assertDatabaseHas('audit_logs', ['action' => 'spmb.daftar_ulang_spmb']);
});

it('panitia unit lain tidak dapat memproses pendaftar', function () {
    $g = gelombangSpmbUji();
    $p = pendaftarUji($g, 'Ahmad Zaki');
    $lain = pengguna('admin_unit', [unit('SMP', 'smp')]);

    expect(fn () => jalankan(VerifikasiPendaftar::class, $lain, ['spmb_pendaftar_id' => $p->id, 'keputusan' => 'batal']))
        ->toThrow(AuthorizationException::class);
});

it('bilah beranda memuat gelombang terbuka dan tujuan cek status diarahkan', function () {
    $g = gelombangSpmbUji();
    $this->get('/')->assertOk()->assertSee('Gelombang 1');
    $this->get('/daftar?tujuan=status')->assertRedirect(route('spmb.status'));
    $this->get('/daftar?gelombang='.$g->id.'&tipe_asrama=non_mukim')->assertOk()->assertSee('value="non_mukim" required checked', false);
});

it('tab status di daftar pendaftar memfilter tanpa error (regresi closure kueri tab)', function () {
    masukSebagai(admin());

    foreach (['verifikasi', 'perbaikan', 'seleksi', 'diterima', 'hasil', 'santri'] as $tab) {
        Livewire\Livewire::test(ManageSpmbPendaftar::class)
            ->set('activeTab', $tab)->assertOk();
    }
});
