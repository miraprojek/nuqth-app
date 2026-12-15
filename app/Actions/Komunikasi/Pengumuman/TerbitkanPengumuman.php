<?php

namespace App\Actions\Komunikasi\Pengumuman;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Models\Pengumuman;
use App\Support\Komunikasi\TargetPengumuman;
use App\Support\Notifikasi\Notifikasi;

/**
 * Terbitkan pengumuman: bila jadwal tayang di masa depan → terjadwal (ditayangkan `pengumuman:tayangkan` tiap menit);
 * bila sudah waktunya → tayang + notifikasi ke target lewat kanal pilihan (idempoten per pengumuman). R2: siaran massal.
 *
 * Input: pengumuman_id
 */
final class TerbitkanPengumuman extends Action
{
    public function __construct(private readonly Notifikasi $notifikasi) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Terbitkan pengumuman';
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

        if (! in_array($p->status, [StatusLayanan::Draf, StatusLayanan::Terjadwal], true)) {
            return ActionResult::rejected('Pengumuman ini sudah tayang atau dibatalkan.');
        }

        $sebelum = ['status' => $p->status->value];

        if ($p->tayang_mulai !== null && $p->tayang_mulai->isFuture()) {
            $p->forceFill(['status' => StatusLayanan::Terjadwal])->save();

            return ActionResult::ok(data: ['id' => $p->id, 'status' => 'terjadwal'], subject: $p, before: $sebelum, after: ['status' => 'terjadwal'],
                message: 'Pengumuman dijadwalkan tayang '.$p->tayang_mulai->format('d/m/Y H:i').'.');
        }

        $penerima = TargetPengumuman::penerima($p->target);
        $antre = $this->notifikasi->kirim('pengumuman', $penerima, ['judul' => $p->judul, 'isi' => $p->isi],
            ['kanal' => $p->kanal, 'kunci' => "pengumuman:{$p->id}", 'sumber' => $p, 'subjek' => $p->judul]);

        $p->forceFill([
            'status' => StatusLayanan::Tayang, 'tayang_mulai' => $p->tayang_mulai ?? now(), 'dikirim_pada' => now(),
            'jumlah_penerima' => count($penerima), 'status_wa' => in_array('wa', $p->kanal, true) ? 'antre' : 'tidak_dikirim',
        ])->save();

        return ActionResult::ok(data: ['id' => $p->id, 'status' => 'tayang', 'penerima' => count($penerima), 'antre' => $antre], subject: $p,
            before: $sebelum, after: ['status' => 'tayang', 'penerima' => count($penerima)],
            message: 'Pengumuman tayang untuk '.count($penerima).' penerima.');
    }
}
