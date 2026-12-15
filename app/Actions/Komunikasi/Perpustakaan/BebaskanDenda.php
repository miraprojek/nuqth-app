<?php

namespace App\Actions\Komunikasi\Perpustakaan;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\PerpustakaanPinjam;

/** Bebaskan denda (dengan alasan, tidak dijurnal karena belum pernah diakui sebagai pendapatan). R2. Input: perpustakaan_pinjam_id, alasan */
final class BebaskanDenda extends Action
{
    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Bebaskan denda perpustakaan';
    }

    public function permission(): string
    {
        return 'perpustakaan.kelola';
    }

    public function feature(): string
    {
        return 'perpustakaan';
    }

    public function rules(array $input): array
    {
        return ['perpustakaan_pinjam_id' => ['required', 'integer', 'exists:perpustakaan_pinjam,id'], 'alasan' => ['required', 'string', 'min:5', 'max:255']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = PerpustakaanPinjam::query()->lockForUpdate()->findOrFail((int) $input['perpustakaan_pinjam_id']);

        if ($p->status_denda !== 'belum') {
            return ActionResult::rejected('Tidak ada denda terbuka.');
        }

        $p->forceFill(['status_denda' => 'dibebaskan', 'catatan' => mb_substr((string) $input['alasan'], 0, 255)])->save();

        return ActionResult::ok(data: ['id' => $p->id], subject: $p, before: ['status_denda' => 'belum'], after: ['status_denda' => 'dibebaskan', 'alasan' => $input['alasan']],
            message: 'Denda dibebaskan.');
    }
}
