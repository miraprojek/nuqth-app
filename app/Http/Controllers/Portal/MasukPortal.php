<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Auth\GerbangMasuk;
use App\Support\Auth\PenentuIdentitas;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Masuk Portal Santri & Wali (D-118). Sejak Tahap 12A (D-132) halaman masuknya satu: GET dialihkan ke
 * /admin/login. POST lama dipertahankan untuk kompatibilitas (PWA/formulir lama) dengan identitas terpadu
 * (Email / NISN / No. HP) dan hanya akun berizin `portal.akses`; akun ber-TOTP tetap diminta kode aplikasi.
 * Pesan gagal seragam + pembatas 5 percobaan / 5 menit per identitas+IP.
 */
final class MasukPortal extends Controller
{
    public function formulir(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user instanceof User && $user->can('portal.akses')) {
            return redirect()->route('portal');
        }

        return redirect()->route('filament.admin.auth.login');
    }

    public function masuk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'identitas' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string', 'max:200'],
        ], [], ['identitas' => 'identitas', 'password' => 'sandi']);

        $identitas = trim((string) $data['identitas']);
        $kunci = 'portal-masuk:'.sha1(Str::lower($identitas).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($kunci, 5)) {
            throw ValidationException::withMessages(['identitas' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($kunci).' detik.']);
        }

        $user = PenentuIdentitas::cari($identitas);

        if (! $user instanceof User || ! Hash::check((string) $data['password'], $user->password) || ! $user->isActive() || ! $user->can('portal.akses')) {
            RateLimiter::hit($kunci, 300);
            event(new Failed('web', null, []));

            throw ValidationException::withMessages(['identitas' => 'Identitas atau kata sandi tidak cocok.']);
        }

        RateLimiter::clear($kunci);

        // Akun ber-TOTP tidak pernah masuk tanpa kode aplikasi (D-133): lanjut ke langkah TOTP di halaman masuk.
        if ($user->hasAppAuthentication()) {
            return redirect()->to(GerbangMasuk::lanjutkan($user, 'sandi_portal'));
        }

        Auth::guard('web')->login($user, $request->boolean('ingat'));
        $request->session()->regenerate();

        return redirect()->to(GerbangMasuk::tujuan($user));
    }

    public function keluar(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('filament.admin.auth.login')->with('pesan', 'Anda sudah keluar. Sampai jumpa.');
    }
}
