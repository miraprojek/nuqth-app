<?php

use App\Actions\Sistem\UbahPengaturan;
use App\Http\Middleware\AutentikasiPerangkat;
use App\Support\Publik\IkonTab;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(fn () => Storage::fake('public'));

function pasangLogo(string $path = 'pondok/logo.png'): string
{
    Storage::disk('public')->put($path, 'gambar');
    app(Settings::class)->set('pondok.logo', $path);

    return '/storage/'.$path.'?v='.Storage::disk('public')->lastModified($path);
}

function pastikanIkon(TestResponse $r, string $url): void
{
    $html = (string) $r->assertOk()->getContent();

    expect(preg_match_all('/<link rel="icon"[^>]*href="([^"]+)"/', $html, $m))->toBe(1)
        ->and($m[1][0])->toBe($url)
        ->and(substr_count($html, 'rel="apple-touch-icon"'))->toBe(1)
        ->and((string) $r->headers->get('Content-Security-Policy'))->toContain("img-src 'self'");
}

it('memakai ikon NUQTH bila logo kosong, berkasnya hilang, atau path tidak wajar', function (string $logo) {
    // Berkas ini ada, jadi yang diuji adalah penolakan path-nya.
    Storage::disk('public')->put('pondok/logo.png', 'gambar');
    app(Settings::class)->set('pondok.logo', $logo);

    expect(IkonTab::data())->toBe(['url' => IkonTab::BAWAAN, 'type' => 'image/png', 'apple' => IkonTab::BAWAAN])
        ->and(File::exists(public_path(IkonTab::BAWAAN)))->toBeTrue();
})->with(['', 'pondok/hilang.png', '../pondok/logo.png', 'pondok/../pondok/logo.png', '/pondok/logo.png', 'http://jahat.test/logo.png', 'HTTPS://jahat.test/logo.png', '\\pondok\\logo.png']);

it('memakai logo pondok dengan URL relatif, versi berkas, dan MIME yang sesuai', function (string $berkas, ?string $type, bool $apple) {
    config(['app.url' => 'https://lain.test']);
    $url = pasangLogo('pondok/'.$berkas);

    expect(IkonTab::data())->toBe(['url' => $url, 'type' => $type, 'apple' => $apple ? $url : IkonTab::BAWAAN]);
})->with([
    ['logo.png', 'image/png', true], ['logo.JPG', 'image/jpeg', true], ['logo.jpeg', 'image/jpeg', true],
    ['logo.webp', 'image/webp', false], ['logo.svg', 'image/svg+xml', false], ['logo.ico', 'image/x-icon', false], ['logo.jfif', null, false],
]);

it('mengganti versi bila berkas ditimpa di path yang sama', function () {
    $lama = pasangLogo();
    touch(Storage::disk('public')->path('pondok/logo.png'), time() + 60);
    clearstatcache();

    expect(IkonTab::data()['url'])->not->toBe($lama)->toStartWith('/storage/pondok/logo.png?v=');
});

it('langsung mengikuti logo yang diganti atau dihapus di pengaturan', function () {
    $lama = pasangLogo();
    pastikanIkon($this->get('/'), $lama);

    Storage::disk('public')->put('pondok/baru.png', 'gambar');
    jalankan(UbahPengaturan::class, admin(), ['values' => ['pondok' => ['logo' => 'pondok/baru.png']]]);
    pastikanIkon($this->get('/'), '/storage/pondok/baru.png?v='.Storage::disk('public')->lastModified('pondok/baru.png'));

    jalankan(UbahPengaturan::class, admin(), ['values' => ['pondok' => ['logo' => null]]]);
    pastikanIkon($this->get('/'), IkonTab::BAWAAN);
});

it('memakai ikon NUQTH tanpa galat saat tabel pengaturan belum ada', function () {
    $asal = DB::getDefaultConnection();
    config(['database.connections.kosong' => ['driver' => 'sqlite', 'database' => ':memory:']]);
    app(Settings::class)->flush();

    try {
        DB::setDefaultConnection('kosong');
        expect(DB::getSchemaBuilder()->hasTable('settings'))->toBeFalse()
            ->and(IkonTab::data()['url'])->toBe(IkonTab::BAWAAN);
    } finally {
        DB::setDefaultConnection($asal);
    }
});

it('memasang satu ikon logo di halaman tamu', function (string $url) {
    $logo = pasangLogo();

    pastikanIkon($this->get($url), $logo);
})->with(['/', '/admin/login', '/portal/luring', '/lapor-aman', '/cbt']);

it('memasang satu ikon logo di panel, portal, dan kiosk', function () {
    $logo = pasangLogo();
    $unit = unit();
    ['token' => $token] = perangkatUji('kiosk', 'harian');

    pastikanIkon($this->withCookie(AutentikasiPerangkat::COOKIE, $token)->get('/kiosk'), $logo);
    pastikanIkon($this->actingAs(admin())->get('/admin'), $logo);
    pastikanIkon($this->actingAs(santriAkun($unit, kelasUji($unit))->user)->get(route('portal')), $logo);
});

it('setiap view ber-<head> selain PDF memasang ikon tab', function () {
    $tanpa = collect(File::allFiles(resource_path('views')))
        ->reject(fn ($f): bool => str_starts_with(str_replace('\\', '/', $f->getRelativePathname()), 'dokumen/'))
        ->filter(fn ($f): bool => preg_match('/<head[\s>]/', $f->getContents()) === 1 && $f->getFilename() !== 'ikon-tab.blade.php')
        ->reject(fn ($f): bool => str_contains($f->getContents(), '<x-nq.ikon-tab />'))
        ->map(fn ($f): string => $f->getRelativePathname())->values()->all();

    expect($tanpa)->toBe([]);
});
