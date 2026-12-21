<?php

use App\Filament\Pages\PengaturanPondok;
use App\Filament\Resources\GaleriPondok\Pages\ManageGaleriPondok;
use App\Models\GaleriPondok;
use App\Support\Settings;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\FileUpload;
use Filament\Schemas\Components\Component;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
| Tahap 12A â€” regresi FileUpload "Menunggu ukuran berkas" (D-134). FilePond mem-fetch URL berkas lama; URL harus
| root-relatif agar sama-origin di host/port mana pun (bukan APP_URL absolut yang gagal CORS dari HP/IP LAN).
*/

beforeEach(fn () => Storage::fake('public'));

/** @return array<string, array{name: string, size: int, type: ?string, url: ?string}> */
function berkasTerunggah(Testable $lw, string $nama): array
{
    $field = $lw->instance()->form->getComponent(
        fn (Component $c): bool => $c instanceof FileUpload && $c->getName() === $nama,
        withHidden: true,
    );

    expect($field)->toBeInstanceOf(FileUpload::class);

    return (array) $field->getUploadedFiles();
}

it('URL disk public root-relatif, tidak bergantung APP_URL', function () {
    config(['app.url' => 'http://127.0.0.1:8000']);

    expect(Storage::disk('public')->url('pondok/logo.png'))->toBe('/storage/pondok/logo.png');
});

it('logo lama di Pengaturan Pondok dimuat dengan url relatif dan ukuran berkas', function () {
    Storage::disk('public')->put('pondok/logo-lama.png', UploadedFile::fake()->image('l.png', 64, 64)->getContent());
    app(Settings::class)->set('pondok.logo', 'pondok/logo-lama.png');
    $this->actingAs(admin());

    $berkas = array_values(berkasTerunggah(Livewire::test(PengaturanPondok::class), 'pondok.logo'));

    expect($berkas)->toHaveCount(1)
        ->and($berkas[0]['url'])->toBe('/storage/pondok/logo-lama.png')
        ->and($berkas[0]['size'])->toBeGreaterThan(0)
        ->and($berkas[0]['type'])->toBe('image/png');
});

it('unggah logo baru JPG/PNG/WebP/SVG tersimpan lalu dimuat ulang tanpa macet', function (string $nama, string $mime) {
    $this->actingAs(admin());
    $isi = $mime === 'image/svg+xml'
        ? UploadedFile::fake()->createWithContent($nama, '<svg xmlns="http://www.w3.org/2000/svg" width="8" height="8"><rect width="8" height="8" fill="#0B5D4B"/></svg>')
        : UploadedFile::fake()->image($nama, 120, 120);

    Livewire::test(PengaturanPondok::class)
        ->fillForm(['pondok.nama' => 'Pondok Uji', 'pondok.status' => 'swasta', 'pondok.logo' => $isi])
        ->call('save')
        ->assertHasNoFormErrors();

    $path = (string) pengaturan('pondok.logo');
    Storage::disk('public')->assertExists($path);

    $berkas = array_values(berkasTerunggah(Livewire::test(PengaturanPondok::class), 'pondok.logo'));
    expect($berkas[0]['url'])->toBe('/storage/'.$path)->and($berkas[0]['size'])->toBeGreaterThan(0);
})->with([
    ['logo.jpg', 'image/jpeg'],
    ['logo.png', 'image/png'],
    ['logo.webp', 'image/webp'],
    ['logo.svg', 'image/svg+xml'],
]);

it('foto utama Galeri Pondok lama dimuat dengan url relatif di form ubah', function () {
    $img = imagecreatetruecolor(1600, 900);
    ob_start();
    imagejpeg($img);
    Storage::disk('public')->put('galeri/asli/lama.jpg', (string) ob_get_clean());

    $this->actingAs(admin());
    $galeri = GaleriPondok::query()->create([
        'judul' => 'Masjid', 'slug' => 'masjid', 'judul_singkat' => 'Masjid', 'kategori' => 'fasilitas',
        'slot_publik' => 'hero', 'foto_asli' => 'galeri/asli/lama.jpg', 'is_tayang' => true, 'urutan' => 1,
    ]);

    $lw = Livewire::test(ManageGaleriPondok::class)->mountAction(TestAction::make('ubah')->table($galeri));
    $field = collect($lw->instance()->getSchema((string) $lw->instance()->getMountedActionSchemaName())?->getFlatComponents(withHidden: true) ?? [])
        ->first(fn (Component $c): bool => $c instanceof FileUpload && $c->getName() === 'foto_asli');

    $berkas = array_values((array) $field?->getUploadedFiles());
    expect($berkas)->toHaveCount(1)
        ->and($berkas[0]['url'])->toBe('/storage/galeri/asli/lama.jpg')
        ->and($berkas[0]['size'])->toBeGreaterThan(0);
});
