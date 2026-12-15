<?php

use App\Actions\Absensi\AktifkanKiosk;
use App\Actions\Absensi\BuatPerangkat;
use App\Actions\Komunikasi\Alumni\KirimTautanTracer;
use App\Actions\Komunikasi\Alumni\SimpanAlumni;
use App\Actions\Komunikasi\Evoting\BeriSuara;
use App\Actions\Komunikasi\Evoting\BukaEvoting;
use App\Actions\Komunikasi\Evoting\SimpanEvoting;
use App\Actions\Komunikasi\Evoting\TutupEvoting;
use App\Actions\Komunikasi\Perpustakaan\BayarDenda;
use App\Actions\Komunikasi\Perpustakaan\KembalikanBuku;
use App\Actions\Komunikasi\Perpustakaan\PinjamBuku;
use App\Actions\Komunikasi\Perpustakaan\SimpanBuku;
use App\Actions\Komunikasi\Perpustakaan\TambahEksemplar;
use App\Actions\Sarpras\Bel\AktifkanProfilBel;
use App\Actions\Sarpras\Bel\BunyikanBel;
use App\Actions\Sarpras\Bel\ProsesBelTerjadwal;
use App\Actions\Sarpras\Bel\SimpanJadwalBel;
use App\Actions\Sarpras\Bel\SimpanProfilBel;
use App\Actions\Surat\BatalkanSuratKeluar;
use App\Actions\Surat\BuatSuratKeluar;
use App\Actions\Surat\TerbitkanSuratKeluar;
use App\Agent\Actor;
use App\Agent\ResultStatus;
use App\Enums\StatusLayanan;
use App\Http\Middleware\AutentikasiPerangkat;
use App\Models\Alumni;
use App\Models\AuditLog;
use App\Models\BelLog;
use App\Models\Evoting;
use App\Models\EvotingPemilih;
use App\Models\EvotingSuara;
use App\Models\LaporanKerusakan;
use App\Models\NotifikasiOutbox;
use App\Models\PerpustakaanEksemplar;
use App\Models\PerpustakaanPinjam;
use App\Models\Ruang;
use App\Models\SuratKeluar;
use App\Models\TracerRespon;
use Database\Seeders\NotifikasiBawaanSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

function suratUji(string $kode, string $tanggal): array
{
    $r = jalankan(BuatSuratKeluar::class, test()->admin, ['kode' => $kode, 'tanggal' => $tanggal, 'tujuan' => 'Wali santri', 'perihal' => 'Undangan', 'isi' => 'Dengan hormat.']);
    expect($r->status)->toBe(ResultStatus::Ok, (string) $r->message);

    return $r->data;
}

beforeEach(function () {
    $this->admin = admin();
});

describe('surat keluar', function () {
    it('menomori surat 001/KODE/BULAN_ROMAWI/TAHUN saat terbit, urut per kode & tahun', function () {
        hariUji('2026-12-14 09:00:00');
        $a = suratUji('UND', '2026-12-14');
        $b = suratUji('UND', '2026-12-15');
        $c = suratUji('SKS', '2026-12-15');

        expect(SuratKeluar::query()->findOrFail($a['id'])->nomor)->toBeNull(); // draf belum bernomor

        foreach ([$a, $b, $c] as $s) {
            jalankan(TerbitkanSuratKeluar::class, $this->admin, ['surat_keluar_id' => $s['id']]);
        }

        expect(SuratKeluar::query()->findOrFail($a['id'])->nomor)->toBe('001/UND/XII/2026')
            ->and(SuratKeluar::query()->findOrFail($b['id'])->nomor)->toBe('002/UND/XII/2026')
            ->and(SuratKeluar::query()->findOrFail($c['id'])->nomor)->toBe('001/SKS/XII/2026');

        // Tahun baru → urutan kembali ke 001.
        hariUji('2027-01-04 09:00:00');
        $d = suratUji('UND', '2027-01-04');
        jalankan(TerbitkanSuratKeluar::class, $this->admin, ['surat_keluar_id' => $d['id']]);
        expect(SuratKeluar::query()->findOrFail($d['id'])->nomor)->toBe('001/UND/I/2027');
    });

    it('memverifikasi surat lewat QR publik dan menandai surat yang dibatalkan', function () {
        hariUji('2026-12-14 09:00:00');
        $s = suratUji('UND', '2026-12-14');
        jalankan(TerbitkanSuratKeluar::class, $this->admin, ['surat_keluar_id' => $s['id']]);
        $surat = SuratKeluar::query()->findOrFail($s['id']);

        expect($surat->kode_verifikasi)->not->toBeNull();
        $this->get('/verifikasi/'.$surat->kode_verifikasi)->assertOk()->assertSee('Surat sah')->assertSee('001/UND/XII/2026');
        $this->get('/verifikasi/TIDAKADA123')->assertSee('Tidak ditemukan');

        jalankan(BatalkanSuratKeluar::class, $this->admin, ['surat_keluar_id' => $surat->id, 'alasan' => 'Salah tujuan surat']);
        $this->get('/verifikasi/'.$surat->kode_verifikasi)->assertOk()->assertSee('Surat dibatalkan');
    });
});

describe('e-voting', function () {
    it('menjaga satu pemilih satu suara dan tidak menyimpan kaitan pemilih–pilihan', function () {
        hariUji('2026-12-14 09:00:00');
        $k = kelasAbsen(3, unit('TMI', 'tmi'));
        $ev = jalankan(SimpanEvoting::class, $this->admin, ['judul' => 'Ketua OSIS', 'pemilih_kelas_ids' => [$k['kelas']->id], 'kandidat' => [['nama' => 'Ali'], ['nama' => 'Umar']]])->data;
        jalankan(BukaEvoting::class, $this->admin, ['evoting_id' => $ev['id']]);
        $e = Evoting::query()->with('kandidat')->findOrFail($ev['id']);
        [$ali, $umar] = [$e->kandidat->firstWhere('nama', 'Ali'), $e->kandidat->firstWhere('nama', 'Umar')];
        $kode = EvotingPemilih::query()->where('evoting_id', $e->id)->orderBy('id')->pluck('kode')->all();

        expect($kode)->toHaveCount(3);

        // Lewat halaman publik: kode dikirim via POST, bukan URL.
        $this->post('/e-voting/cek', ['kode' => strtolower($kode[0])])->assertOk()->assertSee('Ali')->assertSee('Umar');
        $this->post('/e-voting/pilih', ['evoting_id' => $e->id, 'evoting_kandidat_id' => $ali->id, 'kode' => $kode[0]])->assertRedirect();
        jalankan(BeriSuara::class, Actor::publik(), ['evoting_id' => $e->id, 'evoting_kandidat_id' => $umar->id, 'kode_pemilih' => $kode[1]]);

        $ulang = jalankan(BeriSuara::class, Actor::publik(), ['evoting_id' => $e->id, 'evoting_kandidat_id' => $umar->id, 'kode_pemilih' => $kode[0]]);
        expect($ulang->status)->toBe(ResultStatus::Rejected)
            ->and(EvotingSuara::query()->count())->toBe(2);

        // Kotak suara: ID acak, tanpa waktu, tanpa identitas pemilih.
        $kolom = array_keys(EvotingSuara::query()->firstOrFail()->getAttributes());
        expect($kolom)->toEqualCanonicalizing(['id', 'evoting_id', 'evoting_kandidat_id', 'pemilih_hash'])
            ->and(EvotingSuara::query()->pluck('id')->every(fn (string $id): bool => (bool) preg_match('/^[0-9a-f-]{36}$/', $id)))->toBeTrue();

        // Audit mencatat bahwa seseorang memilih, tidak pernah apa pilihannya atau kodenya.
        $audit = AuditLog::query()->where('action', 'komunikasi.evoting.beri_suara')->get();
        expect($audit)->toHaveCount(2);
        foreach ($audit as $a) {
            $json = json_encode([$a->meta, $a->after, $a->before]);
            expect($json)->not->toContain((string) $ali->id.'"')->not->toContain($kode[0])->not->toContain($kode[1]);
        }

        // Penghitungan: hasil agregat, kode & kunci rahasia dimusnahkan.
        jalankan(TutupEvoting::class, $this->admin, ['evoting_id' => $e->id]);
        $e->refresh();
        expect($e->status)->toBe(StatusLayanan::Dihitung)
            ->and($e->rahasia)->toBeNull()
            ->and(collect($e->hasil['kandidat'])->pluck('suara', 'nama')->all())->toBe(['Ali' => 1, 'Umar' => 1])
            ->and($e->hasil['total_pemilih'])->toBe(3)
            ->and(EvotingPemilih::query()->whereNotNull('kode')->orWhereNotNull('kode_hash')->count())->toBe(0);
    });
});

describe('perpustakaan', function () {
    it('menghitung denda per hari kalender terlambat dan menjurnal pembayarannya seimbang', function () {
        hariUji('2026-12-01 09:00:00');
        coaUji();
        $k = kelasAbsen(1, unit('TMI', 'tmi'));
        $buku = jalankan(SimpanBuku::class, $this->admin, ['judul' => 'Fathul Qarib'])->data;
        jalankan(TambahEksemplar::class, $this->admin, ['perpustakaan_buku_id' => $buku['id'], 'jumlah' => 1]);
        $barcode = PerpustakaanEksemplar::query()->value('barcode');

        $pinjam = jalankan(PinjamBuku::class, $this->admin, ['barcode' => $barcode, 'santri_id' => $k['santri'][0]->id]);
        expect($pinjam->data['jatuh_tempo'])->toBe('2026-12-08')
            ->and(PerpustakaanEksemplar::query()->value('status'))->toBe('dipinjam');

        // Eksemplar yang sedang dipinjam tidak bisa dipinjam lagi.
        expect(jalankan(PinjamBuku::class, $this->admin, ['barcode' => $barcode, 'santri_id' => $k['santri'][0]->id])->status)->toBe(ResultStatus::Rejected);

        hariUji('2026-12-14 10:00:00');
        jalankan(KembalikanBuku::class, $this->admin, ['barcode' => strtolower($barcode)]);
        $p = PerpustakaanPinjam::query()->firstOrFail();

        expect($p->hari_terlambat)->toBe(6)
            ->and($p->denda)->toBe(3000)
            ->and($p->status_denda)->toBe('belum')
            ->and(PerpustakaanEksemplar::query()->value('status'))->toBe('tersedia');

        jalankan(BayarDenda::class, $this->admin, ['perpustakaan_pinjam_id' => $p->id]);
        expect($p->fresh()->status_denda)->toBe('lunas')
            ->and($p->fresh()->jurnal_id)->not->toBeNull()
            ->and(jurnalSemuaSeimbang())->toBeTrue();
    });

    it('tidak mendenda pengembalian tepat waktu', function () {
        expect(KembalikanBuku::hitungDenda(Carbon::parse('2026-12-08'), Carbon::parse('2026-12-08 16:00')))->toBe([0, 0])
            ->and(KembalikanBuku::hitungDenda(Carbon::parse('2026-12-08'), Carbon::parse('2026-12-07')))->toBe([0, 0]);
    });
});

describe('laporan kerusakan via QR', function () {
    it('menerima laporan anonim berfoto dari QR ruang tanpa login', function () {
        Storage::fake('local');
        $this->seed(NotifikasiBawaanSeeder::class);
        $ruang = Ruang::query()->create(['unit_id' => unit('TMI', 'tmi')->id, 'kode' => 'R101', 'nama' => 'Kelas 7A', 'jenis' => 'kelas']);

        expect($ruang->kode_lapor)->toMatch('/^[a-z0-9]{10}$/');

        $this->get('/lapor/'.$ruang->kode_lapor)->assertOk()->assertSee('Kelas 7A')->assertHeader('X-Robots-Tag');
        $this->get('/lapor/tidakada99')->assertNotFound();

        $this->post('/lapor/'.$ruang->kode_lapor, [
            'judul' => 'Kipas angin mati', 'uraian' => 'Kipas di pojok tidak berputar.', 'mode' => 'anonim',
            'foto' => UploadedFile::fake()->image('kipas.jpg', 800, 600),
        ])->assertRedirect('/lapor/'.$ruang->kode_lapor)->assertSessionHas('nomor');

        $l = LaporanKerusakan::query()->firstOrFail();
        expect($l->sumber)->toBe('qr')
            ->and($l->pelapor_nama)->toBeNull()
            ->and($l->pelapor_user_id)->toBeNull()
            ->and($l->ruang_id)->toBe($ruang->id)
            ->and($l->status)->toBe(StatusLayanan::Baru);
        Storage::disk('local')->assertExists((string) $l->foto);

        // Bukan gambar → ditolak.
        $this->post('/lapor/'.$ruang->kode_lapor, ['judul' => 'Uji', 'uraian' => 'Berkas bukan gambar.', 'mode' => 'anonim',
            'foto' => UploadedFile::fake()->create('virus.php', 10, 'application/x-php')])->assertSessionHasErrors('foto');
        expect(LaporanKerusakan::query()->count())->toBe(1);
    });
});

describe('bel digital', function () {
    it('membunyikan bel sesuai jadwal hari aktif sekali saja, dan layar bel menerimanya lewat polling', function () {
        hariUji('2026-12-14 06:59:00'); // Senin
        $unit = unit('TMI', 'tmi');
        $profil = jalankan(SimpanProfilBel::class, $this->admin, ['nama' => 'Reguler', 'jenis' => 'reguler', 'unit_id' => $unit->id])->data;
        jalankan(AktifkanProfilBel::class, $this->admin, ['bel_profil_id' => $profil['id']]);
        jalankan(SimpanJadwalBel::class, $this->admin, ['bel_profil_id' => $profil['id'], 'hari' => [1], 'baris' => [
            ['jam' => '07:00', 'label' => 'Masuk', 'teks_tts' => 'Waktunya masuk kelas'], ['jam' => '09:30', 'label' => 'Istirahat'],
        ]]);
        jalankan(SimpanJadwalBel::class, $this->admin, ['bel_profil_id' => $profil['id'], 'hari' => [2], 'baris' => [['jam' => '07:00', 'label' => 'Masuk Selasa']]]);

        $p = jalankan(BuatPerangkat::class, Actor::system(), ['nama' => 'Layar Bel Aula', 'jenis' => 'layar_bel', 'mode' => 'harian', 'unit_id' => $unit->id])->data;
        $token = (string) jalankan(AktifkanKiosk::class, Actor::perangkat((int) $p['id']), ['kode' => $p['kode_aktivasi']])->data['token'];
        $layar = fn (?int $sejak = null) => $this->withCredentials()->withCookie(AutentikasiPerangkat::COOKIE, $token)
            ->getJson('/layar-bel/status'.($sejak === null ? '' : '?sejak='.$sejak));

        $awal = $layar()->assertOk()->assertJsonPath('berikut.label', 'Masuk')->json();
        expect($awal['bunyi'])->toBe([])->and($awal['salat'])->toHaveKeys(['subuh', 'dzuhur', 'ashar', 'maghrib', 'isya']);

        // Belum ada bel tercatat hari ini (terakhir_id = 0): bel pertama tetap diputar. Polling layar ikut memicu penjadwal.
        hariUji('2026-12-14 07:00:20');
        $res = $layar((int) $awal['terakhir_id'])->assertOk()->json();
        expect($res['bunyi'])->toHaveCount(1)
            ->and($res['bunyi'][0]['label'])->toBe('Masuk')
            ->and($res['bunyi'][0]['tts'])->toBe('Waktunya masuk kelas')
            ->and($res['berikut']['label'])->toBe('Istirahat');

        // Polling berikutnya / penjadwal tidak membunyikan ulang.
        hariUji('2026-12-14 07:01:00');
        jalankan(ProsesBelTerjadwal::class, Actor::system());
        expect(BelLog::query()->where('jenis', 'jadwal')->count())->toBe(1)
            ->and($layar((int) $res['terakhir_id'])->json('bunyi'))->toBe([]);

        // Bel manual langsung muncul di layar.
        jalankan(BunyikanBel::class, $this->admin, ['label' => 'Apel darurat', 'teks_tts' => 'Seluruh santri berkumpul di lapangan']);
        expect($layar((int) $res['terakhir_id'])->json('bunyi.0.label'))->toBe('Apel darurat');

        // Halaman layar; token perangkat salah ditolak.
        $this->withCredentials()->withCookie(AutentikasiPerangkat::COOKIE, $token)->get('/layar-bel')->assertOk()->assertSee('data-nq-layar="bel"', false);
        $this->withToken('nqk_palsu')->getJson('/layar-bel/status')->assertUnauthorized();
    });
});

describe('tracer study', function () {
    it('mengirim tautan bertoken, menerima isian sekali, dan menolak token kedaluwarsa/salah', function () {
        hariUji('2026-12-14 09:00:00');
        $this->seed(NotifikasiBawaanSeeder::class);
        $a = jalankan(SimpanAlumni::class, $this->admin, ['nama' => 'Fulan', 'angkatan' => 2024, 'phone' => '6281299990000'])->data;
        $b = jalankan(SimpanAlumni::class, $this->admin, ['nama' => 'Tanpa Kontak', 'angkatan' => 2024])->data;

        $r = jalankan(KirimTautanTracer::class, $this->admin, ['angkatan' => 2024]);
        expect($r->data)->toBe(['dikirim' => 1, 'tanpa_kontak' => 1]);

        // Token hanya ada di pesan; basis data menyimpan hash.
        $isi = NotifikasiOutbox::query()->where('jenis', 'tracer_alumni')->value('isi');
        preg_match('#/tracer/([A-Za-z0-9]{40})#', (string) $isi, $m);
        $token = $m[1] ?? '';
        $alumni = Alumni::query()->findOrFail($a['id']);
        expect($token)->toHaveLength(40)
            ->and($alumni->tracer_token_hash)->toBe(hash('sha256', $token))
            ->and(json_encode(AuditLog::query()->get()))->not->toContain($token);

        $this->get('/tracer/'.$token)->assertOk()->assertSee('Fulan');
        $this->get('/tracer/'.str_repeat('x', 40))->assertNotFound();

        $this->post('/tracer/'.$token, ['kegiatan' => 'kuliah', 'instansi' => 'UIN Jakarta', 'kota' => 'Ciputat', 'relevansi' => 5, 'kepuasan' => 4,
            'rentang_penghasilan' => 'tidak', 'tampil_direktori' => '1'])->assertRedirect();

        expect(TracerRespon::query()->where('alumni_id', $alumni->id)->count())->toBe(1)
            ->and($alumni->fresh()->tracer_token_hash)->toBeNull()
            ->and($alumni->fresh()->tampil_direktori)->toBeTrue();

        // Token sekali pakai.
        $this->post('/tracer/'.$token, ['kegiatan' => 'bekerja', 'relevansi' => 1, 'kepuasan' => 1])->assertSessionHasErrors();
        expect(TracerRespon::query()->count())->toBe(1);

        // Token kedaluwarsa ditolak.
        jalankan(KirimTautanTracer::class, $this->admin, ['alumni_ids' => [$alumni->id]]);
        $isi = NotifikasiOutbox::query()->where('jenis', 'tracer_alumni')->latest('id')->value('isi');
        preg_match('#/tracer/([A-Za-z0-9]{40})#', (string) $isi, $m);
        hariUji('2027-03-01 09:00:00');
        $this->get('/tracer/'.$m[1])->assertNotFound();
    });
});
