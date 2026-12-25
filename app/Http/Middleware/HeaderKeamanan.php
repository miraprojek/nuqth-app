<?php

namespace App\Http\Middleware;

use App\Support\Publik\Captcha;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan untuk semua respons (D-239). CSP dua tingkat: ketat ber-nonce untuk halaman publik, portal, dan kiosk;
 * longgar untuk halaman Livewire/Alpine, yang mengevaluasi ekspresi di atribut (`unsafe-eval`) dan menyisipkan skrip
 * inline tanpa nonce. Header yang sudah diisi controller tidak ditimpa.
 */
final class HeaderKeamanan
{
    /** Halaman yang memuat Livewire/Alpine. Jangan menambah tanpa mencatatnya di docs/KEAMANAN.md. */
    public const ZONA_LIVEWIRE = ['admin', 'admin/*', 'cbt', 'cbt/*', 'tugas-ujian', 'tugas-ujian/*', 'angket-guru', 'angket-guru/*', 'portal/potensi/isi/*'];

    private const TURNSTILE = 'https://challenges.cloudflare.com';

    public function handle(Request $request, Closure $next): Response
    {
        $ketat = ! $request->is(self::ZONA_LIVEWIRE);
        // Nonce membuat browser mengabaikan `unsafe-inline`, jadi hanya dipasang di zona ketat.
        $nonce = $ketat ? Vite::useCspNonce() : null;

        /** @var Response $respons */
        $respons = $next($request);

        $header = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(self), microphone=(self), geolocation=(self), fullscreen=(self), publickey-credentials-get=(self), publickey-credentials-create=(self), payment=(), usb=(), browsing-topics=()',
        ];

        // Dibaca setelah $next: TrustProxies sudah berjalan, jadi HTTPS di belakang proxy ikut dikenali.
        if ($request->isSecure()) {
            $header['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        if (str_starts_with((string) $respons->headers->get('Content-Type', 'text/html'), 'text/html')) {
            $header['Content-Security-Policy'] = self::csp($nonce, $request->is('kiosk'));
        }

        foreach ($header as $nama => $isi) {
            if (! $respons->headers->has($nama)) {
                $respons->headers->set($nama, $isi);
            }
        }

        return $respons;
    }

    /** `$wasm`: TensorFlow pada pengenal wajah kiosk memeriksa dukungan WebAssembly. */
    private static function csp(?string $nonce, bool $wasm): string
    {
        $turnstile = Captcha::driver() === 'turnstile' ? self::TURNSTILE : '';
        $vite = self::serverVite();
        $cdn = self::cdnPublik();
        $skrip = $nonce === null ? "'unsafe-inline' 'unsafe-eval'" : "'nonce-{$nonce}'".($wasm ? " 'wasm-unsafe-eval'" : '');

        $aturan = [
            'default-src' => "'self'",
            'script-src' => "'self' {$skrip} {$turnstile} {$vite}",
            'style-src' => "'self' 'unsafe-inline' {$vite}",
            'img-src' => "'self' data: blob: {$cdn} {$vite}",
            'media-src' => "'self' blob: {$cdn}",
            'font-src' => "'self' data: {$vite}",
            'connect-src' => "'self' blob: {$turnstile} {$vite} ".str_replace('http', 'ws', $vite),
            'worker-src' => "'self' blob:",
            'frame-src' => "'self' blob: {$turnstile}",
            'object-src' => "'self'",
            'frame-ancestors' => "'self'",
            'form-action' => "'self'",
            'base-uri' => "'self'",
        ];

        return implode('; ', array_map(fn (string $n, string $v): string => $n.' '.trim((string) preg_replace('/\s+/', ' ', $v)), array_keys($aturan), $aturan));
    }

    /** Server Vite saat pengembangan (`npm run dev`); kosong bila memakai hasil build. */
    private static function serverVite(): string
    {
        return Vite::isRunningHot() ? rtrim((string) file_get_contents(Vite::hotFile())) : '';
    }

    /** Asal CDN berkas publik bila `PUBLIC_STORAGE_URL` diisi URL lengkap. */
    private static function cdnPublik(): string
    {
        $url = parse_url((string) config('filesystems.disks.public.url'));

        return isset($url['scheme'], $url['host']) ? $url['scheme'].'://'.$url['host'].(isset($url['port']) ? ':'.$url['port'] : '') : '';
    }
}
