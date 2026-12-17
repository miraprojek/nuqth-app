<?php

namespace App\Actions\Agent;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\AgentAksi;
use App\Models\AgentToken;

/**
 * Cabut satu token agent: berhenti seketika; pengajuan R2 miliknya yang masih menunggu ikut dibatalkan. R3.
 *
 * Input: agent_token_id
 */
final class CabutTokenAgent extends Action
{
    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Cabut token AI agent';
    }

    public function permission(): string
    {
        return 'agent.kelola';
    }

    public function rules(array $input): array
    {
        return ['agent_token_id' => ['required', 'integer', 'exists:agent_token,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $token = AgentToken::query()->lockForUpdate()->findOrFail((int) $input['agent_token_id']);

        if ($token->dicabut()) {
            return ActionResult::rejected('Token ini sudah dicabut.');
        }

        $token->forceFill(['dicabut_pada' => now(), 'dicabut_oleh' => $actor->userId])->save();
        $batal = AgentAksi::query()->where('agent_token_id', $token->id)->where('status', AgentAksi::MENUNGGU)->update(['status' => AgentAksi::DIBATALKAN]);

        return ActionResult::ok(data: ['id' => $token->id, 'aksi_dibatalkan' => $batal], subject: $token, before: ['aktif' => true],
            after: ['aktif' => false, 'aksi_dibatalkan' => $batal], message: 'Token agent dicabut.');
    }
}
