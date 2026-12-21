<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Akun\TautkanGoogle;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Auth\GerbangMasuk;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * Masuk / tautkan dengan Google (Tahap 12A, D-133). Hanya akun yang SUDAH ditautkan pemiliknya yang bisa masuk
 * (email Google yang sama tidak cukup); akun ber-TOTP tetap diminta kode aplikasi. Tanpa kredensial di .env,
 * tombol mengembalikan pesan jujur — tidak pernah galat 500.
 */
final class MasukGoogle extends Controller
{
    private const KUNCI_MODE = 'nq_google_mode';

    public static function aktif(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public function arahkan(Request $request): RedirectResponse|SymfonyRedirect
    {
        if (! self::aktif()) {
            return redirect()->to(Filament::getLoginUrl())->with('galat_masuk', 'Masuk dengan Google belum diaktifkan oleh admin pondok. Silakan masuk dengan sandi atau kode email.');
        }

        $request->session()->put(self::KUNCI_MODE, 'masuk');

        return Socialite::driver('google')->redirect();
    }

    public function tautkan(Request $request): RedirectResponse|SymfonyRedirect
    {
        if (! self::aktif()) {
            return back()->with('galat_keamanan', 'Tautan Google belum diaktifkan oleh admin pondok.');
        }

        $request->session()->put(self::KUNCI_MODE, 'tautkan:'.$request->user()?->getAuthIdentifier());
        $request->session()->put('nq_google_kembali', url()->previous());

        return Socialite::driver('google')->redirect();
    }

    public function kembali(Request $request, ActionRunner $runner): RedirectResponse
    {
        $mode = (string) $request->session()->pull(self::KUNCI_MODE, '');
        $login = Filament::getLoginUrl();

        if (! self::aktif() || $mode === '') {
            return redirect()->to($login)->with('galat_masuk', 'Sesi masuk Google tidak valid. Coba lagi.');
        }

        try {
            $google = Socialite::driver('google')->user();
        } catch (Throwable) {
            return redirect()->to($login)->with('galat_masuk', 'Masuk dengan Google dibatalkan atau gagal. Coba lagi.');
        }

        if (str_starts_with($mode, 'tautkan:')) {
            $user = $request->user();
            $kembali = (string) $request->session()->pull('nq_google_kembali', $login);

            if (! $user instanceof User || (string) $user->getAuthIdentifier() !== substr($mode, 8)) {
                return redirect()->to($login);
            }

            try {
                $hasil = $runner->run(app(TautkanGoogle::class), Actor::fromUser($user, ip: $request->ip(), userAgent: $request->userAgent()), ['google_id' => (string) $google->getId(), 'google_email' => $google->getEmail()]);
            } catch (ValidationException $e) {
                return redirect()->to($kembali)->with('galat_keamanan', collect($e->errors())->flatten()->first());
            }

            return redirect()->to($kembali)->with('pesan_keamanan', $hasil->message);
        }

        $user = User::query()->where('google_id', (string) $google->getId())->first();

        if (! $user instanceof User || ! GerbangMasuk::boleh($user)) {
            $request->attributes->set('nq_masuk_via', 'google');
            event(new Failed('web', $user, []));

            return redirect()->to($login)->with('galat_masuk', 'Akun Google ini belum ditautkan ke akun aktif. Masuk dengan sandi, lalu tautkan Google di Keamanan Akun.');
        }

        return redirect()->to(GerbangMasuk::lanjutkan($user, 'google'));
    }
}
