<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Telepon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Masuk Portal Santri & Wali (keputusan pemilik: email ATAU nomor HP + sandi; D-118). Guard `web` yang sama
 * dengan panel, tetapi hanya akun berizin `portal.akses`. Pesan gagal seragam (tidak membocorkan akun mana
 * yang ada) + pembatas 5 percobaan / 5 menit per identitas+IP.
 */
final class MasukPortal extends Controller
{
    public function formulir(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user instanceof User && $user->can('portal.akses')) {
            return redirect()->route('portal');
        }

        return view('portal.masuk');
    }

    public function masuk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'identitas' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string', 'max:200'],
        ], [], ['identitas' => 'email atau nomor HP', 'password' => 'sandi']);

        $identitas = trim((string) $data['identitas']);
        $kunci = 'portal-masuk:'.sha1(Str::lower($identitas).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($kunci, 5)) {
            throw ValidationException::withMessages(['identitas' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($kunci).' detik.']);
        }

        $kolom = str_contains($identitas, '@') ? 'email' : 'phone';
        $nilai = $kolom === 'email' ? Str::lower($identitas) : Telepon::normalisasi($identitas);
        $user = $nilai === null ? null : User::query()->where($kolom, $nilai)->first();

        if (! $user instanceof User || ! Hash::check((string) $data['password'], $user->password) || ! $user->isActive() || ! $user->can('portal.akses')) {
            RateLimiter::hit($kunci, 300);

            throw ValidationException::withMessages(['identitas' => 'Email/nomor HP atau sandi tidak cocok.']);
        }

        RateLimiter::clear($kunci);
        Auth::guard('web')->login($user, $request->boolean('ingat'));
        $request->session()->regenerate();

        // Hanya tujuan di dalam portal yang dihormati: URL /admin yang tersisa di sesi (mis. dari sesi staf
        // sebelumnya) akan berakhir 403 bagi santri/wali.
        $tujuan = (string) $request->session()->pull('url.intended', '');
        $portal = route('portal');

        return redirect()->to($tujuan === $portal || str_starts_with($tujuan, $portal.'/') || str_starts_with($tujuan, $portal.'?') ? $tujuan : $portal);
    }

    public function keluar(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('portal.masuk')->with('pesan', 'Anda sudah keluar. Sampai jumpa.');
    }
}
