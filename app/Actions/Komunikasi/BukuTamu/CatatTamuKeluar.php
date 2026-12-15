<?php

namespace App\Actions\Komunikasi\BukuTamu;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\BukuTamu;

/** Tandai tamu sudah pulang. R1. Input: buku_tamu_id */
final class CatatTamuKeluar extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat tamu pulang';
    }

    public function permission(): string
    {
        return 'buku_tamu.catat';
    }

    public function rules(array $input): array
    {
        return ['buku_tamu_id' => ['required', 'integer', 'exists:buku_tamu,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $t = BukuTamu::query()->withoutGlobalScopes(['unit'])->findOrFail((int) $input['buku_tamu_id']);

        if ($t->keluar_pada !== null) {
            return ActionResult::rejected('Tamu sudah tercatat pulang.');
        }

        $t->forceFill(['keluar_pada' => now()])->save();

        return ActionResult::ok(data: ['id' => $t->id], subject: $t, before: ['keluar_pada' => null], after: ['keluar_pada' => (string) $t->keluar_pada], message: 'Tamu tercatat pulang.');
    }
}
