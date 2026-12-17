<?php

namespace App\Actions\Sistem\Integrasi;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\WebhookKiriman;
use App\Models\WebhookLangganan;

/** Hapus (soft delete) langganan webhook; kiriman yang masih menunggu dibatalkan. R3. Input: webhook_langganan_id */
final class HapusWebhook extends Action
{
    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Hapus webhook';
    }

    public function permission(): string
    {
        return 'api.kelola';
    }

    public function rules(array $input): array
    {
        return ['webhook_langganan_id' => ['required', 'integer', 'exists:webhook_langganan,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $w = WebhookLangganan::query()->lockForUpdate()->findOrFail((int) $input['webhook_langganan_id']);
        $batal = WebhookKiriman::query()->where('webhook_langganan_id', $w->id)->where('status', WebhookKiriman::MENUNGGU)
            ->update(['status' => WebhookKiriman::GAGAL, 'galat' => 'Langganan dihapus.']);
        $w->delete();

        return ActionResult::ok(data: ['id' => $w->id], subject: $w, before: ['nama' => $w->nama, 'url' => $w->url], after: ['dihapus' => true, 'kiriman_dibatalkan' => $batal],
            message: "Webhook \"{$w->nama}\" dihapus.");
    }
}
