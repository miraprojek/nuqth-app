<?php

namespace App\Actions\Ijazah;

use App\Actions\Action;
use App\Actions\Ijazah\Concerns\MemeriksaPengajuan;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusPengajuanIjazah;

/** Menolak pengajuan ijazah dengan alasan (Tahap 12D-2). R2. Santri dapat mengajukan ulang. */
final class TolakPengajuanIjazah extends Action
{
    use MemeriksaPengajuan;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Tolak pengajuan ijazah';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return ($actor->isSystem() || $actor->can('ijazah.setujui') || $actor->can('ijazah.verifikasi_akademik') || $actor->can('ijazah.verifikasi_keuangan')) && $this->bolehPengajuan($actor, $input);
    }

    public function rules(array $input): array
    {
        return ['pengajuan_id' => self::aturanPengajuan(), 'alasan' => ['required', 'string', 'min:10', 'max:500']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = $this->pengajuanBerjalan((int) $input['pengajuan_id']);
        $sebelum = ['status' => $p->status->value];
        $p->fill(['status' => StatusPengajuanIjazah::Ditolak, 'ditolak_oleh' => $actor->userId, 'ditolak_pada' => now(), 'alasan_tolak' => $input['alasan']])->save();

        return ActionResult::ok(data: ['pengajuan_id' => $p->id], subject: $p, before: $sebelum, after: ['status' => $p->status->value, 'alasan' => $input['alasan']], message: 'Pengajuan ijazah ditolak.');
    }
}
