<?php

namespace App\Actions\Sistem\Integrasi;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\WebhookLangganan;
use App\Support\Integrasi\Webhook;

/** Kirim event uji `webhook.uji` ke satu langganan untuk memeriksa penerima & tanda tangan. R1. Input: webhook_langganan_id */
final class UjiWebhook extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Kirim uji webhook';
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
        $w = WebhookLangganan::query()->findOrFail((int) $input['webhook_langganan_id']);

        if (! $w->is_aktif) {
            return ActionResult::rejected('Aktifkan webhook dulu sebelum mengirim uji.');
        }

        Webhook::pancarkan('webhook.uji', ['pesan' => 'Uji webhook dari '.config('app.name'), 'webhook_id' => $w->id], $w->id);

        return ActionResult::ok(data: ['id' => $w->id], subject: $w, before: [], after: ['uji' => true], message: 'Kiriman uji diantrekan. Lihat riwayat kiriman untuk hasilnya.');
    }
}
