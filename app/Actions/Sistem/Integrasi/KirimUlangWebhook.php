<?php

namespace App\Actions\Sistem\Integrasi;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Jobs\KirimWebhook;
use App\Models\WebhookKiriman;
use Illuminate\Support\Facades\DB;

/** Antrekan ulang kiriman webhook yang gagal (percobaan direset; tanda tangan dibuat ulang saat dikirim). R1. Input: webhook_kiriman_id */
final class KirimUlangWebhook extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Kirim ulang webhook';
    }

    public function permission(): string
    {
        return 'api.kelola';
    }

    public function rules(array $input): array
    {
        return ['webhook_kiriman_id' => ['required', 'integer', 'exists:webhook_kiriman,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $k = WebhookKiriman::query()->lockForUpdate()->findOrFail((int) $input['webhook_kiriman_id']);

        if ($k->status !== WebhookKiriman::GAGAL) {
            return ActionResult::rejected('Hanya kiriman berstatus gagal yang bisa dikirim ulang.');
        }

        $k->forceFill(['status' => WebhookKiriman::MENUNGGU, 'percobaan' => 0, 'jadwal_kirim' => now(), 'galat' => null])->save();
        DB::afterCommit(fn () => KirimWebhook::dispatch($k->id));

        return ActionResult::ok(data: ['id' => $k->id], subject: $k, before: ['status' => 'gagal'], after: ['status' => 'menunggu'], message: 'Kiriman diantrekan ulang.');
    }
}
