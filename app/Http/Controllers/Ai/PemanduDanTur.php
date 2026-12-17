<?php

namespace App\Http\Controllers\Ai;

use App\Actions\Action;
use App\Actions\Ai\TanyaPemandu;
use App\Actions\Akun\CatatProgresTur;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

/**
 * Endpoint Pemandu AI & Tur Interaktif (Fase 12, D-129/D-130). Semua lewat Action (ActionRunner): izin → validasi → audit.
 * Konteks halaman Pemandu = token terenkripsi buatan server (`Crypt`), bukan teks bebas dari klien.
 */
final class PemanduDanTur extends Controller
{
    public function __construct(private readonly ActionRunner $runner) {}

    public function pemanduAdmin(Request $request): JsonResponse
    {
        return $this->tanya($request, 'admin');
    }

    public function pemanduPortal(Request $request): JsonResponse
    {
        return $this->tanya($request, 'portal');
    }

    /** POST /tur/progres — JSON dari mesin tur, atau formulir kartu tawaran ("Jangan tampilkan lagi"). */
    public function progres(Request $request): JsonResponse|RedirectResponse
    {
        $hasil = $this->jalankan($request, CatatProgresTur::class, $request->only(['skenario', 'status', 'langkah', 'versi']));

        if ($request->expectsJson()) {
            return response()->json(['ok' => $hasil->isOk(), 'pesan' => $hasil->message], $hasil->isOk() ? 200 : 422);
        }

        return back()->with('pesan', $hasil->isOk() ? 'Tawaran tur tidak akan ditampilkan lagi. Tur tetap bisa dimulai dari Panduan.' : (string) $hasil->message);
    }

    /** POST /tur/nanti — sembunyikan tawaran tur untuk sesi ini saja (tanpa menulis data). */
    public function nanti(Request $request): RedirectResponse
    {
        $skenario = (string) $request->input('skenario');
        abort_unless(preg_match('/^[a-z_]{2,40}$/', $skenario) === 1, 422);
        $request->session()->put("nq-tur-nanti.{$skenario}", true);

        return back();
    }

    private function tanya(Request $request, string $zona): JsonResponse
    {
        $halaman = '';
        $token = (string) $request->input('konteks', '');

        if ($token !== '') {
            try {
                $halaman = (string) Crypt::decryptString($token);
            } catch (DecryptException) {
                $halaman = '';
            }
        }

        try {
            $hasil = $this->jalankan($request, TanyaPemandu::class, [
                'pertanyaan' => (string) $request->input('pertanyaan'), 'zona' => $zona, 'halaman' => mb_substr($halaman, 0, 120),
            ]);
        } catch (ValidationException $e) {
            return response()->json(['ok' => false, 'pesan' => collect($e->errors())->flatten()->first()], 422);
        }

        return response()->json(['ok' => $hasil->isOk(), ...((array) $hasil->data), 'pesan' => $hasil->message], $hasil->isOk() ? 200 : 422);
    }

    /**
     * @param  class-string<Action>  $kelas
     * @param  array<string, mixed>  $input
     */
    private function jalankan(Request $request, string $kelas, array $input): ActionResult
    {
        /** @var User $user */
        $user = $request->user();

        try {
            return $this->runner->run(app($kelas), Actor::fromUser($user, Channel::Web, $request->ip(), $request->userAgent()), $input);
        } catch (AuthorizationException) {
            abort(403, 'Anda tidak berhak melakukan aksi ini.');
        }
    }
}
