<?php

namespace App\Actions\Agent;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\AgentAksi;

/**
 * Agent membatalkan pengajuan R2 miliknya yang masih menunggu (tool `agent_aksi_batalkan`). R1.
 *
 * Input: agent_aksi_id
 */
final class BatalkanAksiAgent extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Batalkan pengajuan aksi agent';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $aksi = AgentAksi::query()->find(self::id($input, 'agent_aksi_id'));

        return $actor->isAgent() && ($aksi === null || $aksi->agent_token_id === $actor->agentTokenId);
    }

    public function rules(array $input): array
    {
        return ['agent_aksi_id' => ['required', 'integer', 'exists:agent_aksi,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $aksi = AgentAksi::query()->lockForUpdate()->findOrFail((int) $input['agent_aksi_id']);

        if (! $aksi->masihMenunggu()) {
            return ActionResult::rejected('Hanya pengajuan yang masih menunggu yang dapat dibatalkan.');
        }

        $aksi->forceFill(['status' => AgentAksi::DIBATALKAN])->save();

        return ActionResult::ok(data: ['id' => $aksi->id, 'status' => $aksi->status], subject: $aksi, before: ['status' => AgentAksi::MENUNGGU],
            after: ['status' => $aksi->status], message: 'Pengajuan dibatalkan.');
    }
}
