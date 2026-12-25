<?php

use App\Http\Middleware\AutentikasiPerangkat;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

function cspDari(TestResponse $r): string
{
    return (string) $r->headers->get('Content-Security-Policy');
}

/** Halaman zona ketat: semua skrip ber-nonce atau berkas sendiri, tanpa handler inline dan tanpa Livewire/Alpine. */
function pastikanKetat(TestResponse $r): void
{
    $csp = cspDari($r);
    expect(preg_match("/script-src [^;]*'nonce-([^']+)'/", $csp, $n))->toBe(1)
        ->and($csp)->not->toContain("'unsafe-eval'")
        ->and(preg_match("/script-src [^;]*'unsafe-inline'/", $csp))->toBe(0);

    $html = (string) $r->getContent();
    preg_match_all('/<script\b([^>]*)>/i', $html, $skrip);
    foreach ($skrip[1] as $atribut) {
        expect(str_contains($atribut, 'src=') || str_contains($atribut, 'application/json') || str_contains($atribut, 'nonce="'.$n[1].'"'))->toBeTrue($atribut);
    }

    expect(preg_match('/<[a-z][^>]*\son[a-z]+\s*=\s*["\']/i', $html))->toBe(0)
        ->and($html)->not->toMatch('/\s(x-data|x-on:|wire:[a-z]+)\b/');
}

it('mengirim header keamanan di setiap zona', function (string $url) {
    $r = $this->get($url);

    $r->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeaderMissing('Strict-Transport-Security');
    expect($r->headers->get('Referrer-Policy'))->not->toBeEmpty()
        ->and($r->headers->get('Permissions-Policy'))->toContain('camera=(self)', 'microphone=(self)', 'geolocation=(self)')
        ->and(cspDari($r))->toContain("frame-ancestors 'self'", "base-uri 'self'", "form-action 'self'", "object-src 'self'", "frame-src 'self'",
            "img-src 'self' data: blob:", "media-src 'self' blob:");
})->with(['/', '/admin/login', '/portal/luring', '/kiosk', '/cbt', '/halaman-yang-tidak-ada']);

it('mengirim HSTS hanya lewat HTTPS', function () {
    $this->get('https://localhost/')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
});

it('memakai CSP ketat di halaman publik', function (string $url) {
    pastikanKetat($this->get($url)->assertOk());
})->with(['/', '/galeri', '/berita', '/privasi', '/hapus-data', '/daftar', '/daftar/status', '/lapor-aman', '/survei-aman', '/e-voting', '/portal/luring']);

it('memakai CSP ketat di portal santri', function (string $rute) {
    $unit = unit();
    $this->actingAs(santriAkun($unit, kelasUji($unit))->user);

    pastikanKetat($this->get(route($rute))->assertOk());
})->with(['portal', 'portal.kehadiran', 'portal.nilai', 'portal.tagihan', 'portal.pesan', 'portal.jadwal', 'portal.potensi', 'portal.profil', 'portal.tutor']);

it('memakai CSP ketat di kiosk', function () {
    ['token' => $token] = perangkatUji('kiosk', 'harian');

    pastikanKetat($this->withCookie(AutentikasiPerangkat::COOKIE, $token)->get('/kiosk')->assertSee('Mulai kiosk'));
});

it('melonggarkan CSP hanya untuk halaman Livewire, tanpa nonce yang mematikan unsafe-inline', function () {
    expect(cspDari($this->get('/admin/login')->assertOk()))->toContain("'unsafe-inline' 'unsafe-eval'")->not->toContain('nonce-');
});

it('mengizinkan Turnstile hanya bila aktif', function () {
    expect(cspDari($this->get('/daftar')))->not->toContain('cloudflare');

    config(['nuqth_publik.captcha.driver' => 'turnstile', 'nuqth_publik.captcha.turnstile_site' => 'uji']);
    expect(substr_count(cspDari($this->get('/daftar')), 'https://challenges.cloudflare.com'))->toBe(3);
});

it('tidak menimpa header controller dan tidak memberi CSP pada berkas', function () {
    Route::get('/uji-header', fn () => response('%PDF', 200, ['Content-Type' => 'application/pdf', 'Referrer-Policy' => 'no-referrer']));

    $this->get('/uji-header')->assertHeader('Referrer-Policy', 'no-referrer')->assertHeaderMissing('Content-Security-Policy')->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('membuat avatar panel tanpa layanan luar', function () {
    $this->actingAs(pengguna('ustadz', [unit()], ['name' => 'Ahmad <b>Fauzi']));

    expect(filament()->getUserAvatarUrl(auth()->user()))->toStartWith('data:image/svg+xml;base64,');
    $this->get('/admin')->assertOk()->assertDontSee('ui-avatars.com', false);
});
