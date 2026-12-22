<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gerbang Mode Pengawas/Penguji di luar panel (Tahap 12C-2, D-151): memakai sesi masuk terpadu. Akses halaman
 * ditentukan oleh penugasan (dicek tiap halaman), bukan izin panel; akun wajib-2FA yang belum memasang TOTP dan akun
 * wajib-ganti-sandi dikirim ke panel dulu agar aturan keamanan akun tetap berlaku.
 */
final class AksesTugasUjian
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return redirect()->guest(route('filament.admin.auth.login'));
        }

        if (! $user->isActive()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return redirect()->route('filament.admin.auth.login')->with('galat_masuk', 'Akun tidak aktif. Hubungi admin pondok.');
        }

        if ($user->wajib2fa() && ! $user->hasAppAuthentication()) {
            return $request->expectsJson() ? response()->json(['pesan' => 'Pasang verifikasi dua langkah di panel lebih dulu.'], 403) : redirect('/admin');
        }

        return app(PastikanKeamananAkun::class)->handle($request, $next);
    }
}
