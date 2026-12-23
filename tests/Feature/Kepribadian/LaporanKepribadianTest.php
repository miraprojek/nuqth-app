<?php

use App\Actions\Kepribadian\CetakLaporanKepribadian;
use App\Actions\Kepribadian\SimpanLaporanKepribadian;
use App\Actions\Kepribadian\TarikLaporanKepribadian;
use App\Actions\Kepribadian\TerbitkanLaporanKepribadian;
use App\Actions\Potensi\Data\HapusDataPotensiSantri;
use App\Actions\Potensi\Persetujuan\CabutPersetujuanPotensi;
use App\Actions\Potensi\Profil\SetujuiProfilPotensi;
use App\Actions\Potensi\Profil\SusunProfilPotensi;
use App\Agent\Actor;
use App\Enums\Semester;
use App\Enums\StatusDokumenVerifikasi;
use App\Enums\StatusLaporanKepribadian;
use App\Enums\StatusSantri;
use App\Filament\Pages\Pembinaan\LaporanKepribadian as HalamanLaporan;
use App\Jobs\CetakLaporanKepribadianJob;
use App\Models\AbsensiHarian;
use App\Models\Alumni;
use App\Models\AsramaGedung;
use App\Models\AuditLog;
use App\Models\Ekskul;
use App\Models\EkskulAnggota;
use App\Models\Kamar;
use App\Models\KamarPenghuni;
use App\Models\KasusBk;
use App\Models\Konseling;
use App\Models\LaporanKepribadian;
use App\Models\LaporanKepribadianCetak;
use App\Models\PotensiProfil;
use App\Models\PresensiAsrama;
use App\Models\PrestasiSantri;
use App\Models\Rapor;
use App\Models\Santri;
use App\Models\User;
use App\Queries\Kepribadian\DataLaporanKepribadian;
use App\Support\Dokumen\DokumenKepribadian;
use App\Support\Portal\KonteksPortal;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    hariUji();
    Storage::fake('local');
    $this->unit = unit();
    $this->kelas = kelasUji($this->unit);
    $this->santri = santriAkun($this->unit, $this->kelas, ['nama' => 'Ahmad Fauzi Ramadhan', 'nis' => '2026001']);
    $this->waliKelas = ustadzUji($this->unit, 'Ustadz Wali Kelas');
    $this->waliKelas->user->syncRoles(['wali_kelas']);
    $this->kelas->update(['wali_kelas_id' => $this->waliKelas->id]);
    $this->musyrif = ustadzUji($this->unit, 'Ustadz Musyrif');
    $this->musyrif->user->syncRoles(['musyrif']);
    $gedung = AsramaGedung::query()->create(['nama' => 'Gedung Uji', 'jk' => 'L', 'unit_id' => $this->unit->id]);
    $this->kamar = Kamar::query()->create(['asrama_gedung_id' => $gedung->id, 'nama' => 'A1', 'kapasitas' => 20, 'musyrif_id' => $this->musyrif->id]);
    KamarPenghuni::query()->create(['kamar_id' => $this->kamar->id, 'santri_id' => $this->santri->id, 'mulai' => '2026-07-13']);
    $this->k = ['kelas_id' => $this->kelas->id, 'semester' => 1];
});

/** Menyimpan catatan wali kelas lalu menerbitkan. */
function terbitKepribadianUji($t, array $isian = []): LaporanKepribadian
{
    jalankan(SimpanLaporanKepribadian::class, $t->waliKelas->user, [...$t->k, 'santri_id' => $t->santri->id, 'catatan_wali_kelas' => 'Ananda tekun dan santun.', ...$isian]);
    jalankan(TerbitkanLaporanKepribadian::class, $t->waliKelas->user, [...$t->k, 'santri_id' => $t->santri->id]);

    return laporanUji($t);
}

function laporanUji($t): LaporanKepribadian
{
    return LaporanKepribadian::query()->withoutGlobalScopes()->where('santri_id', $t->santri->id)->sole();
}

function isiLaporanUji($t): array
{
    return app(DataLaporanKepribadian::class)->untuk($t->santri->fresh(), $t->kelas->fresh(), Semester::Ganjil, null);
}

/** @return array{0: string, 1: string} PDF dan HTML pembuatnya */
function cetakUji(LaporanKepribadian ...$l): array
{
    $data = null;
    View::composer('dokumen.kepribadian.laporan', function ($v) use (&$data): void {
        $data = $v->getData();
    });
    $pdf = app(DokumenKepribadian::class)->laporan(...$l);

    return [$pdf, view('dokumen.kepribadian.laporan', $data)->render()];
}

/** Profil KM + EQ + SQ + IQ + penalaran yang disetujui BK. */
function profilUji($t, bool $setujui = true): PotensiProfil
{
    setujuiUji($t->santri);
    $t->konselor = Actor::fromUser(pengguna('konselor', [$t->unit]));
    isiKmUji(sesiKmUji($t->unit, [$t->kelas]), $t->santri, ['R' => 10, 'L' => 3]);
    $eq = sesiKmUji($t->unit, [$t->kelas], instrumen: 'EQ');
    isiLembarUji($eq, $t->santri, jawabLikertUji($eq, ['KS' => 4, 'PD' => 1]));
    $sq = sesiKmUji($t->unit, [$t->kelas], instrumen: 'SQ');
    isiLembarUji($sq, $t->santri, jawabLikertUji($sq, ['SB' => 4]));
    isiLembarUji(sesiKmUji($t->unit, [$t->kelas], instrumen: 'PENALARAN'), $t->santri, ['PNL-001' => 'a', 'PNL-002' => 'b']);
    iqUji($t->santri, $t->konselor);
    $id = jalankan(SusunProfilPotensi::class, $t->konselor, ['santri_id' => $t->santri->id, 'tahun_ajaran_id' => $t->kelas->tahun_ajaran_id, 'semester' => 1])->data['profil_id'];

    if ($setujui) {
        jalankan(SetujuiProfilPotensi::class, $t->konselor, ['profil_id' => $id]);
    }

    return PotensiProfil::query()->withoutGlobalScopes()->findOrFail($id);
}

function pelanggaranUji($t, string $waktu, int $poin, string $status = 'tercatat'): void
{
    $kategori = DB::table('pelanggaran_kategori')->where('kode', 'KPRUJI')->value('id') ?? DB::table('pelanggaran_kategori')->insertGetId(['unit_id' => $t->unit->id, 'kode' => 'KPRUJI', 'nama' => 'Kategori Rahasia Uji', 'jenis' => 'pelanggaran', 'poin' => 5]);
    DB::table('pelanggaran')->insert(['unit_id' => $t->unit->id, 'tahun_ajaran_id' => $t->kelas->tahun_ajaran_id, 'santri_id' => $t->santri->id, 'pelanggaran_kategori_id' => $kategori, 'waktu' => $waktu, 'poin' => $poin, 'uraian' => 'Uraian Rahasia Uji', 'status' => $status]);
}

function prestasiUji($t, string $judul, string $tingkat, string $tanggal = '2026-10-10', array $ubah = []): void
{
    PrestasiSantri::query()->create(['unit_id' => $t->unit->id, 'tahun_ajaran_id' => $t->kelas->tahun_ajaran_id, 'santri_id' => $t->santri->id, 'judul' => $judul, 'bidang' => 'akademik', 'tingkat' => $tingkat, 'peringkat' => 'Juara 1', 'penyelenggara' => 'Panitia Uji', 'tanggal' => $tanggal, 'poin' => 10, 'status' => 'tercatat', ...$ubah]);
}

it('merangkum kehadiran, asrama, akhlak, prestasi, dan ekskul hanya dari semester ini', function () {
    foreach (['2026-08-03' => 'hadir', '2026-08-04' => 'hadir', '2026-08-05' => 'dispensasi', '2026-08-06' => 'sakit', '2026-08-07' => 'alpa', '2027-02-01' => 'alpa'] as $tanggal => $status) {
        AbsensiHarian::query()->create(['unit_id' => $this->unit->id, 'kelas_id' => $this->kelas->id, 'santri_id' => $this->santri->id, 'tanggal' => $tanggal, 'status' => $status, 'metode' => 'manual', 'kanal' => 'web']);
    }

    foreach (['malam' => 'hadir', 'subuh' => 'pulang'] as $sesi => $status) {
        PresensiAsrama::query()->create(['kamar_id' => $this->kamar->id, 'santri_id' => $this->santri->id, 'tanggal' => '2026-08-03', 'sesi' => $sesi, 'status' => $status]);
    }

    pelanggaranUji($this, '2026-09-01 10:00:00', 5);
    pelanggaranUji($this, '2026-09-02 10:00:00', 10);
    pelanggaranUji($this, '2026-09-03 10:00:00', 50, 'dibatalkan');
    pelanggaranUji($this, '2027-02-03 10:00:00', 50);
    prestasiUji($this, 'Lomba Kelas', 'pondok', '2026-11-01');
    prestasiUji($this, 'Olimpiade Nasional', 'nasional', '2026-08-01');
    prestasiUji($this, 'Prestasi Batal', 'nasional', '2026-08-01', ['status' => 'dibatalkan']);
    prestasiUji($this, 'Prestasi Semester Lain', 'nasional', '2027-03-01');
    $ekskul = Ekskul::query()->create(['unit_id' => $this->unit->id, 'nama' => 'Pramuka', 'bidang' => 'kepemimpinan']);
    EkskulAnggota::query()->create(['ekskul_id' => $ekskul->id, 'santri_id' => $this->santri->id, 'tahun_ajaran_id' => $this->kelas->tahun_ajaran_id, 'peran' => 'ketua', 'nilai_ganjil' => 'A', 'nilai_genap' => 'C']);
    $rapor = ['santri_id' => $this->santri->id, 'kelas_id' => $this->kelas->id, 'unit_id' => $this->unit->id, 'tahun_ajaran_id' => $this->kelas->tahun_ajaran_id, 'semester' => 1, 'template' => 'nasional', 'kepribadian' => ['akhlak' => 'A', 'kebersihan' => 'B'], 'predikat_sikap' => 'baik', 'data' => []];
    $r = Rapor::query()->create([...$rapor, 'status' => 'draft']);
    expect(isiLaporanUji($this)['akhlak']['predikat'])->toBe([])->and(isiLaporanUji($this)['akhlak']['sikap'])->toBeNull();
    $r->update(['status' => 'terbit']);

    $d = isiLaporanUji($this);
    expect($d['kehadiran'])->toMatchArray(['hadir' => 2, 'dispensasi' => 1, 'sakit' => 1, 'alpa' => 1, 'persen' => 60.0])
        ->and($d['asrama'])->toMatchArray(['hadir' => 1, 'pulang' => 1, 'persen' => 50.0])
        ->and($d['akhlak']['pelanggaran'])->toBe(['jumlah' => 2, 'poin' => 15])
        ->and(array_column($d['akhlak']['predikat'], 'huruf'))->toBe(['A', 'B'])->and($d['akhlak']['sikap'])->toBe('Baik')
        ->and(array_column($d['prestasi']['daftar'], 'judul'))->toBe(['Olimpiade Nasional', 'Lomba Kelas'])->and($d['prestasi']['total'])->toBe(2)
        ->and($d['talenta']['ekskul'])->toBe([['nama' => 'Pramuka', 'peran' => 'Ketua', 'nilai' => 'A']])->and($d['talenta']['potensi'])->toBeNull()
        ->and($d['identitas']['asrama'])->toBe('Gedung Uji · A1')->and($d['pejabat']['musyrif']['nama'])->toContain('Ustadz Musyrif');
});

it('tidak pernah memuat rahasia BK, uraian pelanggaran, IQ, atau penalaran di data, PDF, maupun halaman publik', function () {
    profilUji($this);
    $kasus = KasusBk::query()->create(['unit_id' => $this->unit->id, 'santri_id' => $this->santri->id, 'judul' => 'Judul Rahasia BK', 'kategori' => 'disiplin', 'status' => 'terbuka', 'tanggal_buka' => '2026-09-01', 'ringkasan' => 'Ringkasan Rahasia BK']);
    Konseling::query()->create(['unit_id' => $this->unit->id, 'jenis' => 'individu', 'kasus_bk_id' => $kasus->id, 'waktu' => '2026-09-01 10:00:00', 'topik' => 'Topik Rahasia BK', 'catatan' => 'Catatan Rahasia BK']);
    pelanggaranUji($this, '2026-09-01 10:00:00', 5);

    $kueri = [];
    DB::listen(function ($q) use (&$kueri): void {
        $kueri[] = $q->sql;
    });
    $l = terbitKepribadianUji($this);
    expect(implode("\n", $kueri))->not->toMatch('/`(konseling|kasus_bk|laporan_perundungan|uks_\w+|potensi_iq_eksternal)`/');

    [$pdf, $html] = cetakUji($l);
    $publik = $this->get(route('verifikasi.dokumen', $l->verifikasi->kode))->assertOk()->assertSee('TERDAFTAR')->getContent();

    foreach ([(string) json_encode($l->data, JSON_UNESCAPED_UNICODE), $html, $publik] as $isi) {
        expect($isi)->not->toContain('Rahasia')->not->toContain('Penalaran')->not->toContain('CFIT')->not->toContain('Psikolog Uji')->not->toMatch('/\b137\b/');
    }

    expect($html)->toContain('Interpersonal')->toContain('TERVERIFIKASI DIGITAL')->not->toContain($l->verifikasi->url())
        ->and($publik)->not->toContain('2026001')->not->toContain('Ahmad Fauzi Ramadhan')->not->toContain('Interpersonal')->not->toContain('Ananda tekun')->not->toContain('poin')
        ->and($l->verifikasi->kode)->toStartWith('KPR.')->and($l->verifikasi->periode_label)->toContain($this->unit->kode)
        ->and(halamanPdf($pdf))->toBeLessThanOrEqual(3);
});

it('mengabaikan profil yang belum disetujui BK', function () {
    profilUji($this, false);
    expect(isiLaporanUji($this)['talenta']['potensi'])->toBeNull();
});

it('membekukan isi saat terbit: perubahan data sumber tidak mengubah PDF', function () {
    prestasiUji($this, 'Juara Pidato', 'provinsi');
    $l = terbitKepribadianUji($this);
    prestasiUji($this, 'Prestasi Susulan', 'nasional');
    pelanggaranUji($this, '2026-09-01 10:00:00', 5);
    $this->santri->update(['nama' => 'Nama Berubah']);

    [, $html] = cetakUji($l->fresh());
    expect($html)->toContain('Juara Pidato')->toContain('Ahmad Fauzi Ramadhan')->toContain('Tidak ada catatan pelanggaran pada semester ini')
        ->not->toContain('Prestasi Susulan')->not->toContain('Nama Berubah')->not->toContain('>DRAF<');

    // Draf memakai data terbaru, bertanda DRAF, tanpa QR.
    jalankan(TarikLaporanKepribadian::class, $this->waliKelas->user, ['laporan_id' => $l->id, 'alasan' => 'Perbaikan data']);
    [, $draf] = cetakUji($l->fresh());
    expect($draf)->toContain('Prestasi Susulan')->toContain('>DRAF<')->toContain('1 kali, total 5 poin')->not->toContain('TERVERIFIKASI');
});

it('mengembalikan laporan ke draf saat persetujuan EQ dicabut, dan laporan baru tidak lagi memuat potensi', function () {
    profilUji($this);
    $l = terbitKepribadianUji($this);
    expect($l->data['talenta']['potensi']['sumber'])->toBe(['KM', 'EQ', 'SQ'])->and($l->data['talenta']['potensi']['eq'])->not->toBe([]);
    Storage::disk('local')->put('kepribadian/lama.pdf', 'x');
    $cetak = LaporanKepribadianCetak::query()->create(['unit_id' => $this->unit->id, 'kelas_id' => $this->kelas->id, 'semester' => 1, 'status' => 'selesai', 'jumlah' => 1, 'path' => 'kepribadian/lama.pdf']);
    $qr = $l->verifikasi;

    jalankan(CabutPersetujuanPotensi::class, $this->konselor, ['santri_id' => $this->santri->id, 'cakupan' => ['EQ'], 'alasan' => 'Permintaan tertulis wali']);
    $l->refresh();
    expect($l->status)->toBe(StatusLaporanKepribadian::Draf)->and($l->data)->toBeNull()->and($l->catatan_wali_kelas)->toBe('Ananda tekun dan santun.')
        ->and($qr->fresh()->status)->toBe(StatusDokumenVerifikasi::Dicabut)->and($cetak->fresh()->path)->toBeNull();
    Storage::disk('local')->assertMissing('kepribadian/lama.pdf');

    jalankan(TerbitkanLaporanKepribadian::class, $this->waliKelas->user, $this->k);
    expect($l->fresh()->data['talenta']['potensi'])->toBeNull();
});

it('menyembunyikan EQ dan rekomendasi gabungan bila persetujuannya tidak berlaku walau profil masih disetujui', function () {
    profilUji($this);
    // Persetujuan berakhir di luar Action pencabutan: profil masih DISETUJUI_BK, laporan tetap wajib menyaring.
    DB::table('potensi_persetujuan')->where('santri_id', $this->santri->id)->update(['cakupan' => json_encode(['SQ'])]);
    $p = isiLaporanUji($this)['talenta']['potensi'];
    expect($p['sumber'])->toBe(['KM', 'SQ'])->and($p['eq'])->toBe([])->and($p['saran'])->not->toBe([]);
});

it('menarik laporan ketika data potensi dihapus', function () {
    profilUji($this);
    $l = terbitKepribadianUji($this);
    jalankan(HapusDataPotensiSantri::class, $this->konselor, ['santri_id' => $this->santri->id, 'alasan' => 'Permintaan tertulis wali']);
    expect($l->fresh()->status)->toBe(StatusLaporanKepribadian::Draf)->and($l->fresh()->data)->toBeNull();
});

it('membatasi isian: musyrif hanya catatan musyrif kamar binaannya, wali kelas hanya kelasnya', function () {
    $isi = [...$this->k, 'santri_id' => $this->santri->id];
    $simpan = fn ($oleh, array $input) => jalankan(SimpanLaporanKepribadian::class, $oleh, [...$isi, ...$input]);

    $simpan($this->musyrif->user, ['catatan_musyrif' => 'Rajin tahajud.']);
    $simpan($this->waliKelas->user, ['amanah' => 'Ketua kelas']);
    expect(laporanUji($this)->only(['catatan_musyrif', 'amanah']))->toBe(['catatan_musyrif' => 'Rajin tahajud.', 'amanah' => 'Ketua kelas']);

    expect(fn () => $simpan($this->musyrif->user, ['catatan_wali_kelas' => 'x']))->toThrow(AuthorizationException::class)
        ->and(fn () => $simpan($this->waliKelas->user, ['catatan_musyrif' => 'x']))->toThrow(AuthorizationException::class)
        ->and(fn () => $simpan($this->santri->user, ['catatan_wali_kelas' => 'x']))->toThrow(AuthorizationException::class)
        ->and(fn () => $simpan(waliUji($this->santri), ['catatan_wali_kelas' => 'x']))->toThrow(AuthorizationException::class)
        ->and(fn () => $simpan(agentActor(), ['catatan_wali_kelas' => 'x']))->toThrow(AuthorizationException::class);

    // Santri di luar kamar binaan, kelas lain, dan unit lain.
    $lain = santriUji($this->unit, $this->kelas);
    expect(fn () => $simpan($this->musyrif->user, ['santri_id' => $lain->id, 'catatan_musyrif' => 'x']))->toThrow(AuthorizationException::class);
    $asing = ustadzUji($this->unit, 'Wali Lain');
    $asing->user->syncRoles(['wali_kelas']);
    $unitLain = pengguna('admin_unit', [unit('SMP', 'smp')]);

    foreach ([$asing->user, $unitLain] as $u) {
        expect(fn () => $simpan($u, ['catatan_wali_kelas' => 'x']))->toThrow(AuthorizationException::class)
            ->and(fn () => jalankan(TerbitkanLaporanKepribadian::class, $u, $this->k))->toThrow(AuthorizationException::class);
    }

    expect(fn () => jalankan(TerbitkanLaporanKepribadian::class, $this->musyrif->user, $this->k))->toThrow(AuthorizationException::class);
});

it('menolak terbit tanpa catatan wali kelas, menolak ubah setelah terbit, dan mencabut QR saat ditarik', function () {
    jalankan(SimpanLaporanKepribadian::class, $this->musyrif->user, [...$this->k, 'santri_id' => $this->santri->id, 'catatan_musyrif' => 'Baik.']);
    expect(fn () => jalankan(TerbitkanLaporanKepribadian::class, $this->waliKelas->user, $this->k))->toThrow(ValidationException::class);

    $l = terbitKepribadianUji($this);
    expect(fn () => jalankan(SimpanLaporanKepribadian::class, $this->waliKelas->user, [...$this->k, 'santri_id' => $this->santri->id, 'amanah' => 'x']))->toThrow(ValidationException::class);

    $qr = $l->verifikasi;
    jalankan(TarikLaporanKepribadian::class, $this->waliKelas->user, ['laporan_id' => $l->id, 'alasan' => 'Salah ketik']);
    expect($qr->fresh()->status)->toBe(StatusDokumenVerifikasi::Dicabut);
    $this->get(route('verifikasi.dokumen', $qr->kode))->assertOk()->assertDontSee('TERDAFTAR');

    // Baris terhapus dipulihkan, bukan dibuat ulang.
    $l->fresh()->delete();
    jalankan(SimpanLaporanKepribadian::class, $this->waliKelas->user, [...$this->k, 'santri_id' => $this->santri->id, 'amanah' => 'Bendahara']);
    expect(laporanUji($this)->id)->toBe($l->id);
});

it('muat dalam tiga halaman untuk isi terpanjang dan dua halaman untuk isi biasa', function () {
    [$pdf] = cetakUji(terbitKepribadianUji($this));
    expect(halamanPdf($pdf))->toBeLessThanOrEqual(2);

    jalankan(TarikLaporanKepribadian::class, $this->waliKelas->user, ['laporan_id' => laporanUji($this)->id, 'alasan' => 'Isi panjang']);
    profilUji($this);

    foreach (range(1, 14) as $i) {
        prestasiUji($this, "Lomba Karya Tulis Ilmiah Santri Tingkat Nasional Nomor {$i}", 'nasional');
    }

    jalankan(SimpanLaporanKepribadian::class, $this->musyrif->user, [...$this->k, 'santri_id' => $this->santri->id, 'catatan_musyrif' => substr(str_repeat('Ananda disiplin dan menjaga kebersihan. ', 20), 0, 600)]);
    $l = terbitKepribadianUji($this, ['catatan_wali_kelas' => substr(str_repeat('Ananda tekun dan membantu temannya. ', 20), 0, 600), 'amanah' => substr(str_repeat('Ketua bagian bahasa. ', 20), 0, 300), 'catatan_talenta' => substr(str_repeat('Berbakat menulis. ', 30), 0, 400)]);
    [$pdf, $html] = cetakUji($l);
    expect(halamanPdf($pdf))->toBeLessThanOrEqual(3)->and($html)->toContain('4 prestasi lain tidak dimuat');
});

it('mencetak kelas kecil langsung dan lebih dari sepuluh lewat antrean', function () {
    terbitKepribadianUji($this);
    $c = LaporanKepribadianCetak::query()->withoutGlobalScopes()->findOrFail(jalankan(CetakLaporanKepribadian::class, $this->waliKelas->user, $this->k)->data['cetak_id']);
    expect($c->status->value)->toBe('selesai')->and(halamanPdf(Storage::disk('local')->get($c->path)))->toBeLessThanOrEqual(2);

    foreach (range(1, 10) as $i) {
        jalankan(SimpanLaporanKepribadian::class, $this->waliKelas->user, [...$this->k, 'santri_id' => santriUji($this->unit, $this->kelas)->id, 'catatan_wali_kelas' => 'Baik.']);
    }

    expect(jalankan(TerbitkanLaporanKepribadian::class, $this->waliKelas->user, $this->k)->data['jumlah'])->toBe(10);
    Queue::fake();
    $id = jalankan(CetakLaporanKepribadian::class, $this->waliKelas->user, $this->k)->data['cetak_id'];
    Queue::assertPushed(CetakLaporanKepribadianJob::class, 1);
    expect(LaporanKepribadianCetak::query()->withoutGlobalScopes()->find($id)->status->value)->toBe('antre')
        ->and(fn () => jalankan(CetakLaporanKepribadian::class, $this->musyrif->user, $this->k))->toThrow(AuthorizationException::class);
});

it('halaman panel: musyrif mengisi catatan, wali kelas menerbitkan dan menarik, cakupan dijaga', function () {
    $lain = santriUji($this->unit, $this->kelas, ['nama' => 'Santri Luar Kamar']);
    masukSebagai($this->musyrif->user);
    Livewire::test(HalamanLaporan::class)->assertOk()->assertSee('Ahmad Fauzi Ramadhan')->assertDontSee('Santri Luar Kamar')
        ->assertActionHidden('terbitkanKelas')->assertActionHidden('cetakKelas')
        ->callAction(TestAction::make('isi')->arguments(['santri' => $this->santri->id]), ['catatan_musyrif' => 'Rajin tahajud.'])->assertHasNoActionErrors();
    expect(laporanUji($this)->catatan_musyrif)->toBe('Rajin tahajud.');

    masukSebagai($this->waliKelas->user);
    $h = Livewire::test(HalamanLaporan::class)->assertSee('Santri Luar Kamar')
        ->callAction(TestAction::make('isi')->arguments(['santri' => $this->santri->id]), ['catatan_wali_kelas' => 'Tekun.', 'amanah' => 'Ketua kelas'])->assertHasNoActionErrors()
        ->callAction('terbitkanKelas')->assertHasNoActionErrors()->assertSee('Unduh PDF');
    $l = laporanUji($this);
    expect($l->terbit())->toBeTrue()->and($l->catatan_musyrif)->toBe('Rajin tahajud.');
    $this->get(route('filament.admin.kepribadian.laporan', $l->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $h->callAction('cetakKelas');
    $c = LaporanKepribadianCetak::query()->withoutGlobalScopes()->sole();
    expect($this->get(route('filament.admin.kepribadian.massal', $c->id))->assertOk()->headers->get('Cache-Control'))->toContain('no-store');
    $h->callAction(TestAction::make('tarik')->arguments(['laporan' => $l->id]), ['alasan' => 'Salah ketik'])->assertHasNoActionErrors()->assertSee('Pratinjau');
    $this->get(route('filament.admin.kepribadian.massal', $c->id))->assertNotFound();

    // Mengosongkan catatan tersimpan sebagai kosong.
    $h->callAction(TestAction::make('isi')->arguments(['santri' => $this->santri->id]), ['amanah' => '']);
    expect($l->fresh()->amanah)->toBeNull();

    $asing = pengguna('musyrif', [$this->unit]);
    masukSebagai($asing);
    $this->get(route('filament.admin.kepribadian.laporan', $l->id))->assertForbidden();
    masukSebagai(pengguna('bendahara', [$this->unit]));
    $this->get(HalamanLaporan::getUrl())->assertForbidden();
});

it('Portal: wali dan santri hanya melihat laporan terbit miliknya, isinya beku, dan alumni mengunduh dari Brankas', function () {
    jalankan(SimpanLaporanKepribadian::class, $this->waliKelas->user, [...$this->k, 'santri_id' => $this->santri->id, 'catatan_wali_kelas' => 'Catatan Portal Uji']);
    $wali = User::query()->findOrFail(waliUji($this->santri)->userId);
    $draf = laporanUji($this);
    $unduh = route('portal.dokumen', ['laporan-kepribadian', $draf->id]);
    $this->actingAs($wali)->get(route('portal.kepribadian'))->assertOk()->assertSee('Belum ada laporan')->assertDontSee('Catatan Portal Uji');
    $this->get($unduh)->assertNotFound();
    $this->get(route('portal.berkas'))->assertOk()->assertDontSee('Laporan Kepribadian '.$this->unit->kode);

    jalankan(TerbitkanLaporanKepribadian::class, $this->waliKelas->user, $this->k);
    pelanggaranUji($this, '2026-09-01 10:00:00', 5);

    foreach ([$wali, $this->santri->user] as $u) {
        $this->actingAs($u)->get(route('portal.kepribadian'))->assertOk()->assertSee('Catatan Portal Uji')->assertSee('Tidak ada catatan pelanggaran pada semester ini');
        $r = $this->get($unduh)->assertOk();
        expect($r->headers->get('Cache-Control'))->toContain('no-store')->and($r->getContent())->toStartWith('%PDF');
    }

    expect(AuditLog::query()->where('action', 'kepribadian.catat_unduh_kepribadian')->count())->toBe(2);
    $this->actingAs(User::query()->findOrFail(waliUji(santriUji($this->unit, $this->kelas))->userId))->get($unduh)->assertForbidden();

    // Alumni: halaman ringkas santri tidak dibuka, berkasnya tetap di Brankas.
    $this->santri->update(['status' => StatusSantri::Lulus]);
    Alumni::query()->create(['santri_id' => $this->santri->id, 'user_id' => $this->santri->user_id, 'nama' => $this->santri->nama, 'angkatan' => 2027, 'unit_id' => $this->unit->id]);
    $this->santri->user->syncRoles(['alumni']);
    $this->app->forgetInstance(KonteksPortal::class);
    $this->actingAs($this->santri->user->fresh())->get(route('portal.berkas'))->assertOk()->assertSee('Laporan Kepribadian '.$this->unit->kode)->assertSee($unduh);
    $this->get($unduh)->assertOk();

    jalankan(TarikLaporanKepribadian::class, $this->waliKelas->user, ['laporan_id' => $draf->id, 'alasan' => 'Perbaikan data']);
    $this->get($unduh)->assertNotFound();
});
