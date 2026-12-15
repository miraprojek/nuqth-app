<?php

namespace App\Actions\Sistem;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Models\Pengumuman;
use App\Support\Komunikasi\TargetPengumuman;
use App\Support\Notifikasi\Notifikasi;

/**
 * Tayangkan pengumuman terjadwal yang waktunya tiba & turunkan yang melewati `tayang_selesai`. Dijalankan sistem
 * tiap menit. R1.
 */
final class TayangkanPengumumanTerjadwal extends Action
{
    public function __construct(private readonly Notifikasi $notifikasi) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tayangkan pengumuman terjadwal';
    }

    public function permission(): string
    {
        return 'pengumuman.publish';
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $tayang = [];

        Pengumuman::query()->withoutGlobalScopes()->where('status', StatusLayanan::Terjadwal->value)->where('tayang_mulai', '<=', now())
            ->lockForUpdate()->get()->each(function (Pengumuman $p) use (&$tayang): void {
                $penerima = TargetPengumuman::penerima($p->target);
                $this->notifikasi->kirim('pengumuman', $penerima, ['judul' => $p->judul, 'isi' => $p->isi],
                    ['kanal' => $p->kanal, 'kunci' => "pengumuman:{$p->id}", 'sumber' => $p, 'subjek' => $p->judul]);
                $p->forceFill(['status' => StatusLayanan::Tayang, 'dikirim_pada' => now(), 'jumlah_penerima' => count($penerima),
                    'status_wa' => in_array('wa', $p->kanal, true) ? 'antre' : 'tidak_dikirim'])->save();
                $tayang[] = $p->id;
            });

        $selesai = Pengumuman::query()->withoutGlobalScopes()->where('status', StatusLayanan::Tayang->value)->whereNotNull('tayang_selesai')
            ->where('tayang_selesai', '<', now())->update(['status' => StatusLayanan::Selesai->value]);

        return $tayang === [] && $selesai === 0
            ? ActionResult::ok(data: ['tayang' => []], before: [], after: [], message: 'Tidak ada perubahan.')
            : ActionResult::ok(data: ['tayang' => $tayang, 'selesai' => $selesai], before: [], after: ['tayang' => $tayang, 'selesai' => $selesai],
                message: count($tayang).' pengumuman tayang, '.$selesai.' diturunkan.');
    }
}
