<?php

namespace App\Actions\Sistem\Integrasi;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\WebhookLangganan;
use Illuminate\Support\Str;

/** Ganti rahasia HMAC webhook; rahasia baru tampil sekali, yang lama langsung tidak berlaku. R3. Input: webhook_langganan_id */
final class PutarRahasiaWebhook extends Action
{
    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Ganti rahasia webhook';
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
        $rahasia = 'whsec_'.Str::random(40);
        $w->forceFill(['rahasia' => $rahasia])->save();

        return ActionResult::ok(data: ['id' => $w->id, 'rahasia' => $rahasia], subject: $w, before: ['rahasia' => '(lama)'], after: ['rahasia' => '(baru)'],
            message: 'Rahasia diganti. Perbarui penerima webhook.');
    }
}
