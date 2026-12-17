<?php

namespace App\Http\Controllers\Ai;

use App\Actions\Ai\TanyaTutor;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Http\Controllers\Controller;
use App\Integrations\Ai\AiGateway;
use App\Models\AiTutorSesi;
use App\Models\User;
use App\Queries\Ai\KonteksTutor;
use App\Support\Portal\KonteksPortal;
use App\Support\Portal\MenuPortal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * AI Tutor Portal Santri (Fase 12, D-131). Santri SELALU dari KonteksPortal; sesi yang dibuka/dilanjutkan wajib milik
 * santri itu (selain itu 404/403). Logika menulis ada di Action TanyaTutor.
 */
class AiTutorPortal extends Controller
{
    public function __construct(
        private readonly ActionRunner $runner,
        private readonly KonteksTutor $tutor,
    ) {}

    public function halaman(Request $request): View
    {
        $k = app(KonteksPortal::class);
        $santri = $k->santri();
        /** @var User $user */
        $user = $request->user();
        $pemilik = $santri !== null && ! $k->isWali() && (int) $santri->user_id === $user->id && $user->can('ai_tutor.pakai');

        $sesiAktif = null;
        if ($pemilik && $request->filled('sesi') && ! $request->boolean('baru')) {
            $sesiAktif = AiTutorSesi::query()->where('santri_id', $santri->id)->find($request->integer('sesi'));
            abort_if($sesiAktif === null, 404);
        } elseif ($pemilik && ! $request->boolean('baru')) {
            $sesiAktif = AiTutorSesi::query()->where('santri_id', $santri->id)->where('terakhir_aktif_pada', '>=', now()->subHours(6))
                ->latest('terakhir_aktif_pada')->first();
        }

        return view('portal.tutor', [
            'konteks' => $k, 'santri' => $santri, 'anak' => $k->anak(), 'menu' => MenuPortal::nav($k, 'portal.tutor'), 'halaman' => 'portal.tutor',
            'pemilik' => $pemilik,
            'aktif' => app(AiGateway::class)->fiturAktif('tutor'),
            'sedangUjian' => $pemilik && $this->tutor->sedangUjian($santri),
            'mapel' => $pemilik ? $this->tutor->mapel($santri) : [],
            'kuota' => $this->tutor->kuota($user->id),
            'sesiAktif' => $sesiAktif,
            'pesan' => $sesiAktif?->pesan()->orderBy('id')->get() ?? collect(),
            'riwayat' => $pemilik ? $this->tutor->riwayat($santri) : collect(),
        ]);
    }

    public function tanya(Request $request): JsonResponse
    {
        $santri = app(KonteksPortal::class)->santri();
        abort_if($santri === null, 403, 'Tidak ada santri pada akun ini.');
        /** @var User $user */
        $user = $request->user();

        try {
            $hasil = $this->runner->run(app(TanyaTutor::class), Actor::fromUser($user, Channel::Web, $request->ip(), $request->userAgent()), [
                'santri_id' => $santri->id,
                'sesi_id' => $request->filled('sesi_id') ? $request->integer('sesi_id') : null,
                'mapel_id' => $request->filled('mapel_id') ? $request->integer('mapel_id') : null,
                'mode' => (string) $request->input('mode', 'tanya'),
                'pesan' => (string) $request->input('pesan', ''),
            ]);
        } catch (AuthorizationException) {
            abort(403, 'AI Tutor hanya dapat dipakai oleh santri pemilik akun.');
        } catch (ValidationException $e) {
            return response()->json(['ok' => false, 'pesan' => collect($e->errors())->flatten()->first() ?? 'Pertanyaan tidak valid.'], 422);
        }

        if (! $hasil->isOk()) {
            return response()->json(['ok' => false, 'pesan' => $hasil->message], 409);
        }

        /** @var array<string, mixed> $data */
        $data = $hasil->data;

        return response()->json(['ok' => true, ...$data]);
    }
}
