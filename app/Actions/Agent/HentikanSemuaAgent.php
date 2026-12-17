<?php

namespace App\Actions\Agent;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\AgentAksi;
use App\Models\AgentToken;

/**
 * Kill switch (SPEC §13.3): cabut SEMUA token agent aktif sekaligus dan batalkan semua pengajuan R2 yang menunggu. R3.
 *
 * Input: konfirmasi = "HENTIKAN"
 */
final class HentikanSemuaAgent extends Action
{
    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Hentikan semua AI agent';
    }

    public function permission(): string
    {
        return 'agent.kelola';
    }

    public function rules(array $input): array
    {
        return ['konfirmasi' => ['required', 'in:HENTIKAN']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $dicabut = AgentToken::query()->whereNull('dicabut_pada')->update(['dicabut_pada' => now(), 'dicabut_oleh' => $actor->userId]);
        $batal = AgentAksi::query()->where('status', AgentAksi::MENUNGGU)->update(['status' => AgentAksi::DIBATALKAN]);

        return ActionResult::ok(data: ['token_dicabut' => $dicabut, 'aksi_dibatalkan' => $batal], before: [],
            after: ['token_dicabut' => $dicabut, 'aksi_dibatalkan' => $batal],
            message: "{$dicabut} token agent dicabut dan {$batal} pengajuan dibatalkan.");
    }
}
