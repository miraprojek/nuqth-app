<?php

namespace App\Actions\Sistem\Integrasi;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\TokenApi;

/**
 * Cabut token API (langsung tidak berlaku). Baris token dihapus — Sanctum tidak punya status cabut —
 * tetapi jejaknya tetap di audit log. R3. Input: token_id
 */
final class CabutTokenApi extends Action
{
    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Cabut token API';
    }

    public function permission(): string
    {
        return 'api.kelola';
    }

    public function rules(array $input): array
    {
        return ['token_id' => ['required', 'integer', 'exists:personal_access_tokens,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $token = TokenApi::query()->lockForUpdate()->findOrFail((int) $input['token_id']);
        $jejak = ['id' => $token->id, 'nama' => $token->name, 'pemilik' => $token->tokenable_id, 'skop' => $token->skop()];
        $token->delete();

        return ActionResult::ok(data: ['id' => $jejak['id']], before: $jejak, after: ['dicabut' => true], message: "Token \"{$jejak['nama']}\" dicabut.");
    }
}
