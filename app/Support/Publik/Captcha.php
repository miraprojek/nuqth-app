<?php

namespace App\Support\Publik;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * CAPTCHA formulir publik yang dapat ditukar (D-117): `turnstile` (Cloudflare, kunci di .env) atau `soal`
 * (soal hitung lokal disimpan di sesi — bawaan lokal & tes). Keduanya + honeypot `situs_web`; throttle di route.
 */
final class Captcha
{
    public const MADU = 'situs_web';

    public static function driver(): string
    {
        $driver = (string) config('nuqth_publik.captcha.driver', 'soal');

        return $driver === 'turnstile' && filled(config('nuqth_publik.captcha.turnstile_site')) ? 'turnstile' : 'soal';
    }

    /**
     * Soal baru untuk formulir (disimpan di sesi).
     *
     * @return array{driver: string, soal: ?string, kunci_situs: ?string}
     */
    public static function siapkan(string $formulir): array
    {
        if (self::driver() === 'turnstile') {
            return ['driver' => 'turnstile', 'soal' => null, 'kunci_situs' => (string) config('nuqth_publik.captcha.turnstile_site')];
        }

        $a = random_int(2, 9);
        $b = random_int(1, 9);
        session()->put("captcha.{$formulir}", ['jawaban' => $a + $b, 'sampai' => now()->addMinutes(30)->getTimestamp()]);

        return ['driver' => 'soal', 'soal' => "Berapa {$a} + {$b}?", 'kunci_situs' => null];
    }

    /** @throws ValidationException */
    public static function periksa(Request $request, string $formulir): void
    {
        if (filled($request->input(self::MADU))) {
            throw ValidationException::withMessages(['captcha' => 'Permintaan tidak dapat diproses.']);
        }

        $lolos = self::driver() === 'turnstile' ? self::turnstile($request) : self::soal($request, $formulir);

        if (! $lolos) {
            throw ValidationException::withMessages(['captcha' => 'Jawaban verifikasi salah. Coba lagi.']);
        }
    }

    private static function soal(Request $request, string $formulir): bool
    {
        /** @var array{jawaban: int, sampai: int}|null $simpan */
        $simpan = session()->pull("captcha.{$formulir}");

        return $simpan !== null && $simpan['sampai'] >= now()->getTimestamp()
            && (string) $simpan['jawaban'] === trim((string) $request->input('captcha_jawaban'));
    }

    private static function turnstile(Request $request): bool
    {
        try {
            return (bool) Http::asForm()->timeout(5)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret' => (string) config('nuqth_publik.captcha.turnstile_secret'),
                'response' => (string) $request->input('cf-turnstile-response'),
                'remoteip' => $request->ip(),
            ])->json('success', false);
        } catch (Throwable) {
            return false;
        }
    }
}
