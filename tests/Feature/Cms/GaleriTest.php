<?php

use App\Actions\Cms\AjukanHapusData;
use App\Actions\Cms\ArsipkanGaleri;
use App\Actions\Cms\SimpanBerita;
use App\Actions\Cms\SimpanFotoGaleri;
use App\Actions\Cms\SimpanGaleriPondok;
use App\Actions\Cms\TanganiHapusData;
use App\Actions\Cms\TerbitkanBerita;
use App\Actions\Cms\UrutkanGaleri;
use App\Agent\Actor;
use App\Agent\ResultStatus;
use App\Filament\Resources\GaleriPondok\GaleriPondokResource;
use App\Models\Berita;
use App\Models\GaleriFoto;
use App\Models\GaleriPondok;
use App\Models\PermintaanHapusData;
use App\Queries\Publik\BerandaPublik;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/*
| Fase 10 — Galeri Pondok & CMS: foto publik diganti admin lewat Action (Policy → validasi → transaksi → audit),
| varian WebP dibuat setelah commit, cache beranda berversi ikut dibersihkan. Semua unggahan memakai Storage::fake.
*/

beforeEach(function () {
    Storage::fake('public');
});

/** Simpan foto uji (JPEG) di disk public palsu dan kembalikan path-nya. */
function fotoUji(string $nama = 'uji.jpg', int $w = 1800, int $h = 1200, array $warna = [11, 93, 75]): string
{
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, (int) imagecolorallocate($img, ...$warna));
    ob_start();
    imagejpeg($img, null, 85);
    Storage::disk('public')->put('galeri/asli/'.$nama, (string) ob_get_clean());

    return 'galeri/asli/'.$nama;
}

/** @param array<string, mixed> $lain */
function galeriUji(array $lain = []): GaleriPondok
{
    $r = jalankan(SimpanGaleriPondok::class, admin(), [
        'judul' => 'Halaqah Tahfidz Subuh',
        'judul_singkat' => 'Tahfidz',
        'subjudul_singkat' => 'Setoran harian bersama ustadz',
        'kategori' => 'tahfidz',
        'slot_publik' => 'hero',
        'foto_asli' => fotoUji(),
        'keunggulan' => [['ikon' => 'tahfidz', 'judul' => 'Bersanad', 'teks' => 'Pembimbing bersanad.']],
        ...$lain,
    ]);
    expect($r->status)->toBe(ResultStatus::Ok, (string) $r->message);

    return GaleriPondok::query()->findOrFail($r->data['id']);
}

it('menyimpan galeri dan membuat varian WebP dengan ukuran & rasio yang benar', function () {
    $g = galeriUji();

    expect($g->slug)->toBe('halaqah-tahfidz-subuh')
        ->and($g->sudahDiolah())->toBeTrue()
        ->and($g->warna_dominan)->toMatch('/^#[0-9A-F]{6}$/')
        ->and([$g->lebar, $g->tinggi])->toBe([1800, 1200]);

    $disk = Storage::disk('public');
    $ukuran = fn (string $p): array => array_slice((array) getimagesize($disk->path($p)), 0, 2);

    expect($ukuran($g->foto_kartu))->toBe([406, 536])
        ->and($ukuran($g->foto_kartu2x))->toBe([812, 1072])
        ->and($ukuran($g->foto_mini))->toBe([240, 240])
        ->and($ukuran($g->foto_besar))->toBe([1800, 1200]) // tidak pernah diperbesar
        ->and($ukuran($g->foto_detail))->toBe([1600, 1067])
        ->and($g->foto_kartu)->toEndWith('-kartu.webp')
        ->and($g->urlFoto('kartu'))->toStartWith('/storage/galeri/varian/');

    // Audit tercatat untuk simpan & olah varian.
    $this->assertDatabaseHas('audit_logs', ['action' => 'cms.simpan_galeri_pondok']);
});

it('mengganti foto membuat varian baru dan menghapus varian lama', function () {
    $g = galeriUji();
    $lama = $g->foto_kartu;

    jalankan(SimpanGaleriPondok::class, admin(), [
        'galeri_pondok_id' => $g->id, 'judul' => $g->judul, 'judul_singkat' => 'Tahfidz', 'kategori' => 'tahfidz',
        'slot_publik' => 'hero', 'foto_asli' => fotoUji('baru.png', 900, 1400, [201, 162, 39]),
    ]);
    $g->refresh();

    expect($g->foto_kartu)->not->toBe($lama)
        ->and(Storage::disk('public')->exists($lama))->toBeFalse()
        ->and(Storage::disk('public')->exists($g->foto_kartu))->toBeTrue();
});

it('menolak path foto di luar folder galeri atau berkas yang tidak ada', function () {
    $admin = admin();
    foreach (['../.env', 'galeri/asli/tidak-ada.jpg', 'https://images.contoh.test/a.jpg', 'lain/a.jpg'] as $path) {
        expect(fn () => jalankan(SimpanGaleriPondok::class, $admin, [
            'judul' => 'X', 'judul_singkat' => 'X', 'kategori' => 'asrama', 'slot_publik' => 'umum', 'foto_asli' => $path,
        ]))->toThrow(ValidationException::class);
    }
});

it('dry run tidak menyimpan dan tidak membuat varian', function () {
    $r = jalankan(SimpanGaleriPondok::class, admin(), [
        'judul' => 'Coba', 'judul_singkat' => 'Coba', 'kategori' => 'asrama', 'slot_publik' => 'umum', 'foto_asli' => fotoUji(),
    ], dryRun: true);

    expect($r->dryRun)->toBeTrue()
        ->and(GaleriPondok::query()->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles('galeri/varian'))->toBe([]);
});

it('hanya pemegang izin cms.kelola yang dapat mengubah galeri', function () {
    $u = unit();
    $ustadz = pengguna('ustadz', [$u]);
    $humas = pengguna('wakil_humas', [$u]);
    $input = ['judul' => 'A', 'judul_singkat' => 'A', 'kategori' => 'asrama', 'slot_publik' => 'umum', 'foto_asli' => fotoUji()];

    expect(fn () => jalankan(SimpanGaleriPondok::class, $ustadz, $input))->toThrow(AuthorizationException::class);
    expect(jalankan(SimpanGaleriPondok::class, $humas, $input)->status)->toBe(ResultStatus::Ok);

    masukSebagai($ustadz);
    $this->get(GaleriPondokResource::getUrl())->assertForbidden();
    masukSebagai($humas);
    $this->get(GaleriPondokResource::getUrl())->assertOk()->assertSee('A');
});

it('foto pendukung tersimpan berurutan dan ikut tampil di detail publik', function () {
    $g = galeriUji(['slot_publik' => 'unggulan']);
    foreach ([1, 2] as $i) {
        $r = jalankan(SimpanFotoGaleri::class, admin(), ['galeri_pondok_id' => $g->id, 'foto_asli' => fotoUji("p{$i}.jpg"), 'keterangan' => "Foto {$i}"]);
        expect($r->status)->toBe(ResultStatus::Ok, (string) $r->message);
    }

    expect(GaleriFoto::query()->where('galeri_pondok_id', $g->id)->orderBy('urutan')->pluck('keterangan')->all())->toBe(['Foto 1', 'Foto 2'])
        ->and(GaleriFoto::query()->first()?->foto_mini)->not->toBeNull();

    $detail = app(BerandaPublik::class)->detail($g->slug);
    expect($detail)->not->toBeNull()
        ->and($detail['foto'])->toHaveCount(2)
        ->and($detail['keunggulan'][0]['judul'])->toBe('Bersanad');
});

it('setiap perubahan cms membersihkan cache beranda dan urutan mengikuti UrutkanGaleri', function () {
    $beranda = app(BerandaPublik::class);
    $kosong = $beranda->data();
    expect($kosong['cadangan']['hero'])->toBeTrue()
        ->and($kosong['hero'])->toHaveCount(3);

    $a = galeriUji(['judul' => 'Slide A', 'judul_singkat' => 'A']);
    $b = galeriUji(['judul' => 'Slide B', 'judul_singkat' => 'B']);

    $data = $beranda->data();
    expect($data['cadangan']['hero'])->toBeFalse()
        ->and(array_column($data['hero'], 'judul_singkat'))->toBe(['A', 'B']);

    jalankan(UrutkanGaleri::class, admin(), ['urutan' => [$b->id, $a->id]]);
    expect(array_column($beranda->data()['hero'], 'judul_singkat'))->toBe(['B', 'A']);

    jalankan(ArsipkanGaleri::class, admin(), ['galeri_pondok_id' => $b->id]);
    expect(array_column($beranda->data()['hero'], 'judul_singkat'))->toBe(['A'])
        ->and(GaleriPondok::withTrashed()->find($b->id)?->trashed())->toBeTrue();

    jalankan(ArsipkanGaleri::class, admin(), ['galeri_pondok_id' => $b->id, 'pulihkan' => true]);
    expect($beranda->data()['hero'])->toHaveCount(2);
});

it('berita disanitasi, terbit hanya oleh pemegang cms.terbit', function () {
    $admin = admin();
    $r = jalankan(SimpanBerita::class, $admin, [
        'judul' => 'Wisuda Tahfidz 2027',
        'isi' => '<p>Alhamdulillah <strong>40 santri</strong></p><script>alert(1)</script><a href="javascript:alert(1)">x</a><img src=x onerror=alert(1)>',
    ]);
    expect($r->status)->toBe(ResultStatus::Ok, (string) $r->message);

    $berita = Berita::query()->findOrFail($r->data['id']);
    expect($berita->isi)->toContain('<strong>40 santri</strong>')
        ->not->toContain('<script')
        ->not->toContain('javascript:')
        ->not->toContain('onerror')
        ->and($berita->status->value)->toBe('draf');

    $humas = pengguna('wakil_humas', [unit()]);
    expect(jalankan(TerbitkanBerita::class, $humas, ['berita_id' => $berita->id, 'aksi' => 'terbit'])->status)->toBe(ResultStatus::Ok)
        ->and($berita->fresh()?->status->value)->toBe('terbit')
        ->and(Berita::query()->terbit()->count())->toBe(1);
});

it('permintaan hapus data dari publik tercatat lalu ditangani petugas privasi', function () {
    $r = jalankan(AjukanHapusData::class, Actor::publik(), [
        'nama' => 'Ahmad Wali', 'kontak' => '081234567890', 'hubungan' => array_key_first(PermintaanHapusData::HUBUNGAN),
        'alasan' => 'Mohon hapus foto anak kami dari galeri.',
    ]);
    expect($r->status)->toBe(ResultStatus::Ok, (string) $r->message);

    $p = PermintaanHapusData::query()->sole();
    expect($p->nomor)->toStartWith('HD-')
        ->and($p->kontakMasker())->not->toContain('34567');

    expect(fn () => jalankan(TanganiHapusData::class, admin(), ['permintaan_hapus_data_id' => $p->id, 'status' => 'ditolak']))->toThrow(ValidationException::class);
    expect(jalankan(TanganiHapusData::class, admin(), ['permintaan_hapus_data_id' => $p->id, 'status' => 'selesai', 'catatan' => 'Foto dihapus.'])->status)->toBe(ResultStatus::Ok)
        ->and($p->fresh()?->status->value)->toBe('selesai');
});
