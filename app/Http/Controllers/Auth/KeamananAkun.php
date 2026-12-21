<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Akun\DaftarkanPasskey;
use App\Actions\Akun\HapusPasskey;
use App\Actions\Akun\LepasGoogle;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Auth\Passkey\OpsiDaftar;
use App\Support\Auth\Passkey\RelyingParty;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Keamanan Akun (Tahap 12A): lepas Google, daftar/hapus perangkat sidik jari/wajah. Dipakai dari Profil panel dan
 * Profil portal; semua perubahan lewat Action (audit).
 */
final class KeamananAkun extends Controller
{
    private const KUNCI_OPSI = 'nq_passkey_daftar';

    public function __construct(private readonly ActionRunner $runner) {}

    public function lepasGoogle(Request $request): RedirectResponse
    {
        $hasil = $this->runner->run(app(LepasGoogle::class), $this->actor($request));

        return back()->with('pesan_keamanan', $hasil->message);
    }

    public function opsiPasskey(Request $request, OpsiDaftar $opsi): JsonResponse
    {
        if (($alasan = RelyingParty::siapkan($request)) !== null) {
            return response()->json(['message' => $alasan], 422);
        }

        /** @var User $user */
        $user = $request->user();
        $json = (string) $opsi->execute($user);
        $request->session()->put(self::KUNCI_OPSI, $json);

        return response()->json(['opsi' => json_decode($json, true)]);
    }

    public function simpanPasskey(Request $request): JsonResponse
    {
        $opsi = $request->session()->pull(self::KUNCI_OPSI);

        if (! is_string($opsi) || ($alasan = RelyingParty::siapkan($request)) !== null) {
            return response()->json(['message' => $alasan ?? 'Sesi pendaftaran habis. Coba lagi.'], 422);
        }

        try {
            $hasil = $this->runner->run(app(DaftarkanPasskey::class), $this->actor($request), [
                'nama' => (string) $request->input('nama', 'Perangkat'),
                'token_passkey' => (string) $request->input('passkey', ''),
                'token_opsi' => $opsi,
                'host' => $request->getHost(),
            ]);
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first()], 422);
        }

        $request->session()->flash('pesan_keamanan', $hasil->message);

        return response()->json(['message' => $hasil->message]);
    }

    public function hapusPasskey(Request $request, int $passkey): RedirectResponse
    {
        $hasil = $this->runner->run(app(HapusPasskey::class), $this->actor($request), ['passkey_id' => $passkey]);

        return back()->with($hasil->isOk() ? 'pesan_keamanan' : 'galat_keamanan', $hasil->message);
    }

    private function actor(Request $request): Actor
    {
        /** @var User $user */
        $user = $request->user();

        return Actor::fromUser($user, ip: $request->ip(), userAgent: $request->userAgent());
    }
}
