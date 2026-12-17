<?php

namespace App\Actions\Sistem\Integrasi;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\TokenApi;

/** Perpanjang masa berlaku token API (maks. 90 hari dari hari ini). R3. Input: token_id, berlaku_hari */
final class PerpanjangTokenApi extends Action
{
    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Perpanjang token API';
    }

    public function permission(): string
    {
        return 'api.kelola';
    }

    public function rules(array $input): array
    {
        return [
            'token_id' => ['required', 'integer', 'exists:personal_access_tokens,id'],
            'berlaku_hari' => ['required', 'integer', 'between:1,'.(int) config('nuqth.api.token_maks_hari', 90)],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $token = TokenApi::query()->lockForUpdate()->findOrFail((int) $input['token_id']);
        $sebelum = $token->expires_at?->toDateTimeString();
        $token->forceFill(['expires_at' => now()->addDays((int) $input['berlaku_hari'])->endOfDay()])->save();

        return ActionResult::ok(data: ['id' => $token->id], subject: $token, before: ['kedaluwarsa_pada' => $sebelum],
            after: ['kedaluwarsa_pada' => $token->expires_at?->toDateTimeString()], message: 'Masa berlaku token diperpanjang.');
    }
}
