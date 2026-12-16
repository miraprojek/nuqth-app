<?php

namespace App\Actions\Sistem\Integrasi;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\TokenApi;

/** Tombol darurat: cabut SEMUA token REST API sekaligus. R3. Input: konfirmasi = "CABUT SEMUA" */
final class CabutSemuaTokenApi extends Action
{
    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Cabut semua token API';
    }

    public function permission(): string
    {
        return 'api.kelola';
    }

    public function rules(array $input): array
    {
        return ['konfirmasi' => ['required', 'in:CABUT SEMUA']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ids = TokenApi::query()->pluck('id')->all();

        if ($ids === []) {
            return ActionResult::ok(data: ['jumlah' => 0], message: 'Tidak ada token aktif.');
        }

        TokenApi::query()->whereIn('id', $ids)->delete();

        return ActionResult::ok(data: ['jumlah' => count($ids)], before: ['token_ids' => $ids], after: ['dicabut' => count($ids)],
            message: count($ids).' token API dicabut.');
    }
}
