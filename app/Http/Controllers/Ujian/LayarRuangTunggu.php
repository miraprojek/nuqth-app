<?php

namespace App\Http\Controllers\Ujian;

use App\Enums\StatusEvent;
use App\Http\Controllers\Controller;
use App\Models\UjianEvent;
use App\Queries\Ujian\LayarLisan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Layar Ruang Tunggu ujian lisan, publik lewat token acak (Tahap 12C-2, D-158). Hanya hidup saat event berlangsung,
 * tidak diindeks, tidak di-cache, dan tanpa data pribadi (lihat LayarLisan).
 */
final class LayarRuangTunggu extends Controller
{
    public function halaman(string $token): Response
    {
        $event = $this->event($token);

        return response()->view('ujian.layar-lisan', ['event' => $event, 'pos' => LayarLisan::untuk($event), 'token' => $token])
            ->withHeaders(self::KEPALA);
    }

    public function data(string $token): JsonResponse
    {
        return response()->json(['pos' => LayarLisan::untuk($this->event($token)), 'jam' => now()->format('H.i')])->withHeaders(self::KEPALA);
    }

    private const KEPALA = ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex, nofollow'];

    private function event(string $token): UjianEvent
    {
        $event = strlen($token) === 40 ? UjianEvent::query()->withoutGlobalScopes()->where('layar_token', $token)->first() : null;
        abort_if($event === null || $event->status !== StatusEvent::Berlangsung, 404);

        return $event;
    }
}
