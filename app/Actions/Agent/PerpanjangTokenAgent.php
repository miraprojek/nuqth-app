<?php

namespace App\Actions\Agent;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\AgentToken;

/**
 * Perpanjang masa berlaku token agent yang belum dicabut (maks. 90 hari dari sekarang). R3.
 *
 * Input: agent_token_id, masa_hari (1–90)
 */
final class PerpanjangTokenAgent extends Action
{
    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Perpanjang token AI agent';
    }

    public function permission(): string
    {
        return 'agent.kelola';
    }

    public function rules(array $input): array
    {
        return [
            'agent_token_id' => ['required', 'integer', 'exists:agent_token,id'],
            'masa_hari' => ['required', 'integer', 'min:1', 'max:'.BuatTokenAgent::MAKS_HARI],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $token = AgentToken::query()->lockForUpdate()->findOrFail((int) $input['agent_token_id']);

        if ($token->dicabut()) {
            return ActionResult::rejected('Token yang sudah dicabut tidak dapat diperpanjang. Buat token baru.');
        }

        $sebelum = $token->kedaluwarsa_pada?->toDateString();
        $token->forceFill(['kedaluwarsa_pada' => now()->addDays((int) $input['masa_hari'])])->save();

        return ActionResult::ok(data: ['id' => $token->id, 'kedaluwarsa_pada' => $token->kedaluwarsa_pada?->toIso8601String()], subject: $token,
            before: ['kedaluwarsa_pada' => $sebelum], after: ['kedaluwarsa_pada' => $token->kedaluwarsa_pada?->toDateString()],
            message: 'Token diperpanjang sampai '.$token->kedaluwarsa_pada?->format('d/m/Y').'.');
    }
}
