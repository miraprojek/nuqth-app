<?php

namespace App\Actions\Sistem;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\PushSubscription;

/**
 * Simpan/hapus langganan Web Push peramban milik pengguna sendiri. R1. Tidak butuh izin khusus selain login.
 *
 * Input: endpoint, p256dh?, auth?, user_agent?, hapus?
 */
final class LanggananPush extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Langganan notifikasi peramban';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->userId !== null && ! $actor->isAgent();
    }

    public function rules(array $input): array
    {
        return [
            'endpoint' => ['required', 'url:https', 'max:2000'],
            'p256dh' => ['nullable', 'string', 'max:255'],
            'auth' => ['nullable', 'string', 'max:255'],
            'user_agent' => ['nullable', 'string', 'max:255'],
            'hapus' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $hash = hash('sha256', (string) $input['endpoint']);

        if ((bool) ($input['hapus'] ?? false)) {
            $jumlah = PushSubscription::query()->where('endpoint_hash', $hash)->where('user_id', $actor->userId)->delete();

            return ActionResult::ok(data: ['dihapus' => $jumlah], before: ['langganan' => $jumlah > 0], after: ['langganan' => false], message: 'Notifikasi peramban dimatikan.');
        }

        $l = PushSubscription::query()->updateOrCreate(['endpoint_hash' => $hash], [
            'user_id' => $actor->userId, 'endpoint' => $input['endpoint'], 'p256dh' => $input['p256dh'] ?? null,
            'auth' => $input['auth'] ?? null, 'user_agent' => isset($input['user_agent']) ? mb_substr((string) $input['user_agent'], 0, 255) : null,
        ]);

        return ActionResult::ok(data: ['id' => $l->id], subject: $l, before: [], after: ['langganan' => true], message: 'Notifikasi peramban aktif.');
    }
}
