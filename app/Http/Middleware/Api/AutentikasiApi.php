<?php

namespace App\Http\Middleware\Api;

use App\Agent\Actor;
use App\Agent\ActorContext;
use App\Api\Masalah;
use App\Api\Skop;
use App\Models\TokenApi;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentikasi REST API v1 (D-120): hanya `Authorization: Bearer <token>` Sanctum (tanpa sesi/cookie).
 * Token kedaluwarsa ditolak Sanctum; di sini: akun aktif, daftar IP, lalu Actor kanal `api` dengan izin
 * pemilik ∩ skop yang menjadi konteks seluruh permintaan (cakupan unit global scope ikut Actor ini).
 */
final class AutentikasiApi
{
    public function handle(Request $request, Closure $next): Response
    {
        // Selesaikan token per permintaan (guard yang tersimpan dari permintaan sebelumnya dalam proses sama tidak dipakai ulang).
        Auth::forgetGuards();
        Auth::shouldUse('sanctum');
        $user = Auth::guard('sanctum')->user();
        $token = $user instanceof User ? $user->currentAccessToken() : null;

        if (! $user instanceof User || ! $token instanceof TokenApi) {
            return Masalah::respons('tidak_terautentikasi', 'Kirim header `Authorization: Bearer <token>` yang masih berlaku.');
        }

        if (! $user->isActive()) {
            return Masalah::respons('akun_nonaktif');
        }

        $ip = (string) $request->ip();
        $daftar = array_values(array_filter($token->ip_diizinkan ?? [], fn (string $v): bool => $v !== ''));

        if ($daftar !== [] && ! IpUtils::checkIp($ip, $daftar)) {
            return Masalah::respons('ip_ditolak');
        }

        $actor = Actor::api($user->id, $token->id, Skop::izinEfektif($user, $token->skop()), $ip, $request->userAgent());
        $request->attributes->set('actor', $actor);
        $request->attributes->set('token_api', $token);

        /** @var Response */
        return ActorContext::run($actor, fn (): Response => $next($request));
    }
}
