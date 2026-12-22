<?php

namespace App\Actions\Ijazah;

use App\Actions\Action;
use App\Actions\Ijazah\Concerns\MemeriksaPengajuan;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\IjazahClearance;

/** Verifikasi bebas tanggungan keuangan oleh bendahara (Tahap 12D-2). R2. Ditolak bila masih ada tunggakan tanpa dispensasi. */
final class VerifikasiKeuanganIjazah extends Action
{
    use MemeriksaPengajuan;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Verifikasi keuangan ijazah';
    }

    public function permission(): string
    {
        return 'ijazah.verifikasi_keuangan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehPengajuan($actor, $input);
    }

    public function rules(array $input): array
    {
        return ['pengajuan_id' => self::aturanPengajuan()];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = $this->pengajuanBerjalan((int) $input['pengajuan_id']);
        self::tolakBilaTertahan($this->segarkan($p)->filter(fn (IjazahClearance $c): bool => $c->syarat->keuangan()));
        $sebelum = ['status' => $p->status->value];
        $p->fill(['keuangan_oleh' => $actor->userId, 'keuangan_pada' => now()]);
        self::majukanStatus($p);
        $p->save();

        return ActionResult::ok(data: ['pengajuan_id' => $p->id, 'status' => $p->status->value], subject: $p, before: $sebelum,
            after: ['status' => $p->status->value, 'keuangan' => 'terverifikasi'], message: 'Verifikasi keuangan tersimpan.');
    }
}
