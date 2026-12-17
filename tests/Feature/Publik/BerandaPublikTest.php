<?php

use App\Actions\Cms\SimpanBerita;
use App\Actions\Cms\SimpanGaleriPondok;
use App\Actions\Cms\TerbitkanBerita;
use App\Agent\ResultStatus;
use App\Models\GaleriPondok;
use App\Models\PermintaanHapusData;
use Illuminate\Support\Facades\Storage;

/*
| Fase 10 M2 — Portal Publik sinematik: beranda membaca Galeri Pondok (hero/unggulan) dengan cadangan lokal,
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
            expect(str_starts_with($url, $host) || str_starts_with($url, 'https://wa.me/'))->toBeTrue("URL eksternal: {$url}");
        }
    }
    expect($html)->not->toContain('higgs.ai');
}

it('beranda memakai aset cadangan lokal saat galeri kosong', function () {
    $html = $this->get('/')->assertOk()
        ->assertSee('data-nq-hero', false)
        ->assertSee('/images/publik/demo/hero-1-besar.webp', false)
        ->assertSee('Tahfidz 30 Juz')
        ->assertSee('id="nq-tpl-detail"', false)
        ->getContent();

    expect(substr_count((string) $html, 'data-nq-slide '))->toBe(3)
        ->and(substr_count((string) $html, 'data-nq-terbang '))->toBe(8);
    tanpaUrlEksternal((string) $html);
});

it('beranda menampilkan galeri hero & unggulan dinamis sesuai urutan', function () {
    $b = galeriPublikUji(['judul' => 'Hero Kedua', 'judul_singkat' => 'Kedua', 'urutan' => 2]);
    $a = galeriPublikUji(['judul' => 'Hero Pertama', 'judul_singkat' => 'Pertama', 'urutan' => 1]);
    galeriPublikUji(['judul' => 'Kelas Sains', 'judul_singkat' => 'Lab Sains', 'kategori' => 'akademik', 'slot_publik' => 'unggulan']);
    galeriPublikUji(['judul' => 'Tidak Tayang', 'judul_singkat' => 'Tersembunyi', 'is_tayang' => false]);

    $html = (string) $this->get('/')->assertOk()
        ->assertSeeInOrder(['Pertama', 'Kedua'])
        ->assertSee('Lab Sains')
        ->assertSee($a->urlFoto('besar'), false)
        ->assertDontSee('Tersembunyi')
        ->assertDontSee('/images/publik/demo/hero-1-besar.webp', false)
        ->getContent();

    expect(substr_count($html, 'data-nq-slide '))->toBe(2)
        ->and(substr_count($html, 'data-nq-terbang '))->toBe(1)
        ->and($b->urlFoto('mini'))->toStartWith('/storage/galeri/varian/');
    tanpaUrlEksternal($html);
});

it('mengganti foto galeri langsung mengubah beranda (cache berversi)', function () {
    $g = galeriPublikUji();
    $lama = $g->urlFoto('besar');
    $this->get('/')->assertSee($lama, false);

    jalankan(SimpanGaleriPondok::class, admin(), [
        'galeri_pondok_id' => $g->id, 'judul' => $g->judul, 'judul_singkat' => 'Bina Malam', 'kategori' => 'kegiatan',
        'slot_publik' => 'hero', 'foto_asli' => fotoPublikUji('ganti.jpg', [201, 162, 39]),
    ]);
    $baru = $g->fresh()?->urlFoto('besar');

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
