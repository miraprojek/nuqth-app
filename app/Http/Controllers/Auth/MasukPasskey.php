<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Auth\GerbangMasuk;
use App\Support\Auth\Passkey\OpsiMasuk;
use App\Support\Auth\Passkey\RelyingParty;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\LaravelPasskeys\Actions\FindPasskeyToAuthenticateAction;
use Throwable;

/**
 * Masuk dengan sidik jari/wajah (Tahap 12A, D-133). Setelah perangkat terverifikasi, akun ber-TOTP tetap diarahkan
 * ke langkah kode aplikasi (GerbangMasuk::lanjutkan) — tidak ada jalan pintas melewati 2FA.
 */
final class MasukPasskey extends Controller
{
    public function opsi(Request $request, OpsiMasuk $opsi): JsonResponse
    {
        if (($alasan = RelyingParty::siapkan($request)) !== null) {
            return response()->json(['message' => $alasan], 422);
        }

        return response()->json(['opsi' => json_decode($opsi->execute(), true)]);
    }

    public function masuk(Request $request, FindPasskeyToAuthenticateAction $cari): JsonResponse
    {
        $data = $request->validate(['passkey' => ['required', 'string', 'max:20000']]);
        $opsi = $request->session()->pull('passkey-authentication-options');

        if (! is_string($opsi) || ($alasan = RelyingParty::siapkan($request)) !== null) {
            return response()->json(['message' => $alasan ?? 'Sesi verifikasi habis. Coba lagi.'], 422);
        }

        try {
            $user = $cari->execute($data['passkey'], $opsi)?->authenticatable;
        } catch (Throwable) {
            $user = null;
        }

        if (! $user instanceof User || ! GerbangMasuk::boleh($user)) {
            $request->attributes->set('nq_masuk_via', 'passkey');
            event(new Failed('web', $user instanceof User ? $user : null, []));

            return response()->json(['message' => 'Sidik jari/wajah ini belum terhubung ke akun aktif. Masuk dengan sandi, lalu daftarkan perangkat di Keamanan Akun.'], 422);
        }

        return response()->json(['redirect' => GerbangMasuk::lanjutkan($user, 'passkey')]);
    }
}
