<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\PengalihSesi;
use Closure;
use Filament\Auth\MultiFactor\Http\Middleware\EnsureMultiFactorAuthenticationIsEnabled;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

/**
 * Verifikasi dua langkah wajib hanya untuk peran di config('nuqth_izin.wajib_2fa') (SPEC §14, D-017).
 *
 * Filament mewajibkan MFA untuk seluruh panel; middleware ini menggantikan middleware Filament
 * agar kewajiban berlaku per peran. Dilewati saat Super Admin sedang "masuk sebagai".
 */
class WajibkanDuaLangkah
{
    public function handle(Request $request, Closure $next): mixed
    {
        $user = Filament::auth()->user();

        if (! $user instanceof User || ! $user->wajib2fa() || PengalihSesi::sedangAktif()) {
            return $next($request);
        }

        return app(EnsureMultiFactorAuthenticationIsEnabled::class)->handle($request, $next);
    }
}
