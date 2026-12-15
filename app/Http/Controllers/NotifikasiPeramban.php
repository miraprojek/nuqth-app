<?php

namespace App\Http\Controllers;

use App\Actions\Sistem\LanggananPush;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Web Push "tickle" (D-095): layanan push hanya membangunkan service worker tanpa isi; service worker lalu
 * mengambil notifikasi in-app terbaru dari endpoint ini (sesi login yang sama). Isi tidak pernah ke pihak ketiga.
 */
final class NotifikasiPeramban extends Controller
{
    public function terbaru(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $n = $user->unreadNotifications()->latest()->first();
        $data = is_array($n?->data) ? $n->data : [];

        return response()->json($n === null ? ['judul' => (string) pengaturan('pondok.nama', config('app.name')), 'isi' => 'Ada pemberitahuan baru.', 'url' => url('/admin')] : [
            'judul' => Str::limit((string) ($data['title'] ?? 'Pemberitahuan'), 80),
            'isi' => Str::limit(strip_tags((string) ($data['body'] ?? '')), 180),
            'url' => url('/admin'),
        ], 200, ['Cache-Control' => 'no-store']);
    }

    public function langganan(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $hasil = app(ActionRunner::class)->run(app(LanggananPush::class), Actor::fromUser($user, Channel::Web, $request->ip(), $request->userAgent()), [
                'endpoint' => (string) $request->input('endpoint'),
                'p256dh' => $request->input('keys.p256dh'),
                'auth' => $request->input('keys.auth'),
                'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
                'hapus' => $request->boolean('hapus'),
            ]);
        } catch (ValidationException $e) {
            return response()->json(['status' => 'rejected', 'message' => collect($e->errors())->flatten()->first()], 422);
        }

        return response()->json(['status' => $hasil->isOk() ? 'ok' : 'rejected', 'message' => $hasil->message], $hasil->isOk() ? 200 : 422);
    }
}
