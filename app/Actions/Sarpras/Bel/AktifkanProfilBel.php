<?php

namespace App\Actions\Sarpras\Bel;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\BelProfil;

/** Aktifkan satu profil bel; profil lain pada unit yang sama otomatis nonaktif (mis. beralih ke jadwal Ramadhan). R1. */
final class AktifkanProfilBel extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Aktifkan profil bel';
    }

    public function permission(): string
    {
        return 'bel.kelola';
    }

    public function feature(): string
    {
        return 'bel_digital';
    }

    public function rules(array $input): array
    {
        return ['bel_profil_id' => ['required', 'integer', 'exists:bel_profil,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = BelProfil::query()->lockForUpdate()->findOrFail((int) $input['bel_profil_id']);
        $lama = BelProfil::query()->where('aktif', true)->where(fn ($q) => $p->unit_id === null ? $q->whereNull('unit_id') : $q->where('unit_id', $p->unit_id))
            ->whereKeyNot($p->id)->pluck('nama')->all();
        BelProfil::query()->where(fn ($q) => $p->unit_id === null ? $q->whereNull('unit_id') : $q->where('unit_id', $p->unit_id))->whereKeyNot($p->id)->update(['aktif' => false]);
        $p->forceFill(['aktif' => true])->save();

        return ActionResult::ok(data: ['id' => $p->id], subject: $p, before: ['aktif' => $lama], after: ['aktif' => $p->nama], message: "Profil \"{$p->nama}\" aktif.");
    }
}
