<?php

namespace App\Http\Middleware;

use App\Models\PerangkatAbsen;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentikasi perangkat absen (D-042): `Authorization: Bearer <token>` (pembaca RFID)
 * atau cookie terenkripsi `nuqth_kiosk` (tablet kiosk). Perangkat nonaktif/token salah → 401.
 */
final class AutentikasiPerangkat
{
    public const COOKIE = 'nuqth_kiosk';

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken() ?? $request->cookie(self::COOKIE);
        $perangkat = is_string($token) ? PerangkatAbsen::dariToken($token) : null;

        if ($perangkat === null) {
            return response()->json([
                'status' => 'rejected',
                'message' => 'Token perangkat tidak sah atau perangkat sedang nonaktif.',
            ], 401);
        }

        $request->attributes->set('perangkat', $perangkat);

        return $next($request);
    }
}
