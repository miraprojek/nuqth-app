<?php

namespace App\Actions\Organisasi;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\MasaKhidmat;

/** Catat unduhan Excel susunan pengurus satu masa khidmat (D-221). R1. */
final class CatatEksporPengurus extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ekspor susunan pengurus';
    }

    public function permission(): string
    {
        return 'organisasi.tugaskan';
    }

    /** Cakupan baca (global scope): unit sendiri dan pondok. */
    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && MasaKhidmat::query()->whereKey(self::id($input, 'masa_khidmat_id'))->exists();
    }

    public function rules(array $input): array
    {
        return ['masa_khidmat_id' => ['required', 'integer']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $m = MasaKhidmat::query()->findOrFail((int) $input['masa_khidmat_id']);

        return ActionResult::ok(data: ['id' => $m->id], subject: $m, before: [], after: ['format' => 'xlsx', 'masa_khidmat' => $m->nama], message: 'Ekspor dicatat.');
    }
}
