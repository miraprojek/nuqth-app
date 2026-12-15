<?php

namespace App\Actions\Komunikasi\Pengumuman;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Models\Pengumuman;

/** Batalkan/akhiri pengumuman (draf, terjadwal, atau tayang → diturunkan). Tidak menarik pesan terkirim. R1. Input: pengumuman_id */
final class BatalkanPengumuman extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Turunkan pengumuman';
    }

    public function permission(): string
    {
        return 'pengumuman.publish';
    }

    public function rules(array $input): array
    {
        return ['pengumuman_id' => ['required', 'integer', 'exists:pengumuman,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = Pengumuman::query()->lockForUpdate()->findOrFail((int) $input['pengumuman_id']);

        if (in_array($p->status, [StatusLayanan::Dibatalkan, StatusLayanan::Selesai], true)) {
            return ActionResult::rejected('Pengumuman ini sudah tidak tayang.');
        }

        $sebelum = $p->status->value;
        $baru = $p->status === StatusLayanan::Tayang ? StatusLayanan::Selesai : StatusLayanan::Dibatalkan;
        $p->forceFill(['status' => $baru, 'tayang_selesai' => $baru === StatusLayanan::Selesai ? now() : $p->tayang_selesai])->save();

        return ActionResult::ok(data: ['id' => $p->id], subject: $p, before: ['status' => $sebelum], after: ['status' => $baru->value],
            message: $baru === StatusLayanan::Selesai ? 'Pengumuman diturunkan.' : 'Pengumuman dibatalkan.');
    }
}
