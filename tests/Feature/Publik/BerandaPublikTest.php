<?php

use App\Actions\Cms\SimpanBerita;
use App\Actions\Cms\SimpanGaleriPondok;
use App\Actions\Cms\TerbitkanBerita;
use App\Agent\ResultStatus;
use App\Models\GaleriPondok;
use App\Models\PermintaanHapusData;
use App\Models\SpmbGelombang;
use App\Support\FeatureFlags;
use App\Support\Settings;
use Illuminate\Support\Facades\Storage;

/*
| Fase 10 M2 — Portal Publik: beranda membaca Galeri Pondok (hero/unggulan) tanpa konten contoh (D-250),
| detail program (target foto terbang), galeri, berita, privasi, hapus data ber-CAPTCHA. Tanpa URL eksternal.
*/

beforeEach(function () {
    Storage::fake('public');
});

function fotoPublikUji(string $nama, array $warna = [11, 93, 75]): string
{
    $img = imagecreatetruecolor(1200, 900);
    imagefill($img, 0, 0, (int) imagecolorallocate($img, ...$warna));
    ob_start();
    imagejpeg($img, null, 85);
    Storage::disk('public')->put('galeri/asli/'.$nama, (string) ob_get_clean());

    return 'galeri/asli/'.$nama;
}

/** @param array<string, mixed> $lain */
function galeriPublikUji(array $lain = []): GaleriPondok
{
    $r = jalankan(SimpanGaleriPondok::class, admin(), [
        'judul' => 'Malam Bina Santri', 'judul_singkat' => 'Bina Malam', 'subjudul_singkat' => 'Muhasabah dan qiyamul lail',
        'kategori' => 'kegiatan', 'slot_publik' => 'hero', 'foto_asli' => fotoPublikUji(uniqid('f').'.jpg'), ...$lain,
    ]);
    expect($r->status)->toBe(ResultStatus::Ok, (string) $r->message);

    return GaleriPondok::query()->findOrFail($r->data['id']);
}

/** Semua src/srcset/url(...) di HTML harus relatif atau ke host aplikasi sendiri. */
function tanpaUrlEksternal(string $html): void
{
    preg_match_all('/(?:src|href|srcset)="([^"]+)"|url\(\'?([^\')]+)\'?\)/', $html, $m);
    $host = rtrim((string) config('app.url'), '/');
    foreach (array_filter([...$m[1], ...$m[2]]) as $nilai) {
        foreach (preg_split('/,\s*/', $nilai) ?: [] as $bagian) {
            $url = strtok(trim($bagian), ' ');
            if ($url === false || ! preg_match('#^(https?:)?//#', $url)) {
                continue;
            }
            expect(str_starts_with($url, $host) || str_starts_with($url, 'https://wa.me/') || $url === 'https://nuqth.id')->toBeTrue("URL eksternal: {$url}");
        }
    }
    expect($html)->not->toContain('higgs.ai');
}

it('beranda tanpa isi admin tidak menampilkan konten contoh atau bagian kosong', function () {
    $html = (string) $this->get('/')->assertOk()
        ->assertSee('id="layanan"', false)
        ->assertDontSee('/images/publik/demo/', false)
        ->assertDontSee('Tahfidz 30 Juz')
        ->assertDontSee('id="program"', false)
        ->assertDontSee('id="nq-tpl-detail"', false)
        ->assertDontSee('Kabar pondok')
        ->assertDontSee('Agenda')
        ->assertDontSee('href="'.route('publik.galeri').'"', false)
        ->assertDontSee('href="'.route('publik.berita').'"', false)
        ->assertDontSee('tel:', false)
        ->assertDontSee('mailto:', false)
        ->getContent();

    expect(substr_count($html, 'data-nq-terbang '))->toBe(0);
    tanpaUrlEksternal($html);
});

it('beranda menampilkan unit, logo, kontak, dan co-branding dari data', function () {
    unit('TMI');
    unit('SMP', 'smp')->delete();
    $this->get('/')->assertSee('Unit TMI')->assertDontSee('Unit SMP')->assertDontSee('nq-pb-logo', false)
        ->assertSee('<a href="https://nuqth.id" rel="noopener">Ditenagai oleh NUQTH APP</a>', false);

    $atur = app(Settings::class);
    $atur->set('pondok.logo', 'pondok/logo.png');
    $atur->set('pondok.telepon', '0812 3456 7890');
    $atur->set('pondok.nama_arab', 'معهد الاختبار');
    $this->get('/')->assertSee('src="/storage/pondok/logo.png"', false)->assertSee('href="tel:081234567890"', false)
        ->assertSee('dir="rtl" lang="ar"', false);
});

it('pintu SPMB mengikuti modul dan gelombang yang terbuka', function () {
    $u = unit('TMI');
    $lain = unit('SMP', 'smp');
    $tombol = 'class="nq-pil nq-pil--ivory"';

    $this->get('/')->assertSee('Pendaftaran belum dibuka')->assertSee(url('/daftar/status'), false)->assertDontSee($tombol, false);

    $g = SpmbGelombang::query()->create(['unit_id' => $u->id, 'nama' => 'Gelombang 1', 'buka' => today()->subDay(), 'tutup' => today()->addDay(), 'is_aktif' => true]);
    $this->get('/')->assertSee($tombol, false)->assertSee('Gelombang 1, Unit TMI')->assertSee('?gelombang='.$g->id, false);

    app(FeatureFlags::class)->set('spmb', false);
    app(FeatureFlags::class)->set('spmb', false, $lain->id);
    $this->get('/')->assertDontSee('/daftar', false)->assertDontSee('Gelombang 1');
});

it('semua tautan internal beranda dapat dibuka tamu', function () {
    galeriPublikUji(['slot_publik' => 'unggulan']);
    $r = jalankan(SimpanBerita::class, admin(), ['judul' => 'Kabar Uji', 'isi' => '<p>Isi.</p>']);
    jalankan(TerbitkanBerita::class, admin(), ['berita_id' => $r->data['id'], 'aksi' => 'terbit']);
    auth()->logout();

    preg_match_all('/<a[^>]+href="([^"#]+)"/', (string) $this->get('/')->getContent(), $m);
    $tautan = array_filter(array_unique($m[1]), fn (string $t): bool => str_starts_with($t, (string) config('app.url')) || str_starts_with($t, '/'));

    expect(count($tautan))->toBeGreaterThan(9);
    foreach ($tautan as $t) {
        expect($this->get(html_entity_decode($t))->getStatusCode())->toBeIn([200, 302], $t);
    }
});

it('beranda menampilkan foto hero lalu unggulan sesuai urutan', function () {
    $b = galeriPublikUji(['judul' => 'Hero Kedua', 'judul_singkat' => 'Kedua', 'urutan' => 2]);
    $a = galeriPublikUji(['judul' => 'Hero Pertama', 'judul_singkat' => 'Pertama', 'urutan' => 1]);
    galeriPublikUji(['judul' => 'Kelas Sains', 'judul_singkat' => 'Lab Sains', 'kategori' => 'akademik', 'slot_publik' => 'unggulan']);
    galeriPublikUji(['judul' => 'Tidak Tayang', 'judul_singkat' => 'Tersembunyi', 'is_tayang' => false]);

    $html = (string) $this->get('/')->assertOk()
        ->assertSeeInOrder(['Pertama', 'Kedua'])
        ->assertSee('Lab Sains')
        ->assertSee($a->urlFoto('kartu'), false)
        ->assertDontSee('Tersembunyi')
        ->assertDontSee('/images/publik/demo/', false)
        ->getContent();

    expect(substr_count($html, 'data-nq-terbang '))->toBe(3)
        ->and($b->urlFoto('mini'))->toStartWith('/storage/galeri/varian/');
    tanpaUrlEksternal($html);
});

it('mengganti foto galeri langsung mengubah beranda (cache berversi)', function () {
    $g = galeriPublikUji();
    $lama = $g->urlFoto('kartu');
    $this->get('/')->assertSee($lama, false);

    jalankan(SimpanGaleriPondok::class, admin(), [
        'galeri_pondok_id' => $g->id, 'judul' => $g->judul, 'judul_singkat' => 'Bina Malam', 'kategori' => 'kegiatan',
        'slot_publik' => 'hero', 'foto_asli' => fotoPublikUji('ganti.jpg', [201, 162, 39]),
    ]);
    $baru = $g->fresh()?->urlFoto('kartu');

    expect($baru)->not->toBe($lama);
    $this->get('/')->assertSee((string) $baru, false)->assertDontSee($lama, false);
});

it('halaman detail program bisa dibuka langsung dan 404 bila tidak ada', function () {
    $g = galeriPublikUji(['slot_publik' => 'unggulan', 'deskripsi' => 'Kegiatan pembinaan malam hari.',
        'keunggulan' => [['ikon' => 'kalender', 'judul' => 'Terjadwal', 'teks' => 'Setiap Kamis malam.']]]);

    $this->get('/program/'.$g->slug)->assertOk()
        ->assertSee('data-nq-detail-isi', false)
        ->assertSee('data-judul-halaman', false)
        ->assertSee('Malam Bina Santri')
        ->assertSee('Terjadwal')
        ->assertSee('Daftar SPMB Jalur Ini');

    $this->get('/program/contoh-tahfidz-30-juz')->assertOk()->assertSee('Program Tahfidz 30 Juz');
    $this->get('/program/tidak-ada')->assertNotFound();
});

it('galeri dapat disaring per kategori', function () {
    galeriPublikUji(['judul' => 'Kamar Putra', 'judul_singkat' => 'Kamar Putra', 'kategori' => 'asrama', 'slot_publik' => 'umum']);
    galeriPublikUji(['judul' => 'Lab Komputer', 'judul_singkat' => 'Lab Komputer', 'kategori' => 'fasilitas', 'slot_publik' => 'umum']);

    $this->get('/galeri')->assertOk()->assertSee('Kamar Putra')->assertSee('Lab Komputer');
    $this->get('/galeri?kategori=asrama')->assertOk()->assertSee('Kamar Putra')->assertDontSee('Lab Komputer');
});

it('berita hanya menampilkan yang terbit', function () {
    $admin = admin();
    $r = jalankan(SimpanBerita::class, $admin, ['judul' => 'Wisuda Tahfidz Angkatan 5', 'ringkasan' => 'Sebanyak 40 santri diwisuda.', 'isi' => '<p>Alhamdulillah.</p><script>alert(1)</script>']);
    $draf = jalankan(SimpanBerita::class, $admin, ['judul' => 'Draf Rahasia', 'isi' => '<p>Belum.</p>']);
    jalankan(TerbitkanBerita::class, $admin, ['berita_id' => $r->data['id'], 'aksi' => 'terbit']);

    $this->get('/berita')->assertOk()->assertSee('Wisuda Tahfidz Angkatan 5')->assertDontSee('Draf Rahasia');
    $this->get('/')->assertSee('Wisuda Tahfidz Angkatan 5');
    $this->get('/berita/wisuda-tahfidz-angkatan-5')->assertOk()->assertSee('Alhamdulillah.')->assertDontSee('alert(1)', false);
    $this->get('/berita/draf-rahasia')->assertNotFound();
    expect($draf->status)->toBe(ResultStatus::Ok);
});

it('halaman privasi tampil', function () {
    $this->get('/privasi')->assertOk()->assertSee('Kebijakan Privasi')->assertSee(route('publik.hapus-data'), false);
});

it('permintaan hapus data publik wajib lolos CAPTCHA dan honeypot', function () {
    $isian = ['nama' => 'Ahmad Fauzi', 'kontak' => '081234567890', 'hubungan' => 'wali', 'alasan' => 'Mohon hapus foto anak saya di galeri.'];

    // Jawaban salah ditolak.
    $this->get('/hapus-data')->assertOk()->assertSee('Verifikasi: Berapa');
    $this->post('/hapus-data', [...$isian, 'captcha_jawaban' => '999'])->assertSessionHasErrors('captcha');

    // Honeypot terisi ditolak walau jawaban benar.
    $this->get('/hapus-data');
    $jawaban = session('captcha.hapus-data.jawaban');
    $this->post('/hapus-data', [...$isian, 'captcha_jawaban' => (string) $jawaban, 'situs_web' => 'http://spam.test'])->assertSessionHasErrors('captcha');
    expect(PermintaanHapusData::query()->count())->toBe(0);

    // Jawaban benar tercatat sekali; soal tidak bisa dipakai ulang.
    $this->get('/hapus-data');
    $jawaban = session('captcha.hapus-data.jawaban');
    $this->post('/hapus-data', [...$isian, 'captcha_jawaban' => (string) $jawaban])
        ->assertRedirect(route('publik.hapus-data'))->assertSessionHas('nomor');
    $this->post('/hapus-data', [...$isian, 'captcha_jawaban' => (string) $jawaban])->assertSessionHasErrors('captcha');

    expect(PermintaanHapusData::query()->count())->toBe(1)
        ->and(PermintaanHapusData::query()->first()?->status->value)->toBe('baru');
    $this->assertDatabaseHas('audit_logs', ['action' => 'cms.ajukan_hapus_data']);
});
