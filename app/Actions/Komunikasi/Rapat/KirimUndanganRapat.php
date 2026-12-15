<?php

namespace App\Actions\Komunikasi\Rapat;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Models\Rapat;
use App\Models\User;
use App\Support\Notifikasi\Notifikasi;
use App\Support\Notifikasi\Penerima;

/** Kirim undangan rapat ke peserta lewat in-app + WA (idempoten per rapat & jadwal). R1. Input: rapat_id */
final class KirimUndanganRapat extends Action
{
    public function __construct(private readonly Notifikasi $notifikasi) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Kirim undangan rapat';
    }

    public function permission(): string
    {
        return 'rapat.kelola';
    }

    public function rules(array $input): array
    {
        return ['rapat_id' => ['required', 'integer', 'exists:rapat,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $r = Rapat::query()->withoutGlobalScopes(['unit'])->with('peserta')->lockForUpdate()->findOrFail((int) $input['rapat_id']);

        if ($r->status !== StatusLayanan::Dijadwalkan) {
            return ActionResult::rejected('Rapat tidak dalam status dijadwalkan.');
        }

        $penerima = User::query()->whereIn('id', $r->peserta->pluck('user_id'))->get()->map(fn (User $u): Penerima => Penerima::user($u))->all();
        $waktu = $r->mulai->translatedFormat('l, j F Y H:i');
        $antre = $this->notifikasi->kirim('persetujuan_internal', $penerima,
            ['jenis' => 'undangan rapat', 'judul' => "{$r->judul} — {$waktu}".($r->tempat ? " di {$r->tempat}" : '')],
            ['kanal' => ['inapp', 'wa', 'push'], 'kunci' => "rapat:{$r->id}:".$r->mulai->format('YmdHi'), 'subjek' => 'Undangan rapat', 'sumber' => $r]);
        $r->forceFill(['undangan_dikirim_pada' => now()])->save();

        return ActionResult::ok(data: ['id' => $r->id, 'antre' => $antre], subject: $r, before: [], after: ['undangan' => count($penerima)],
            message: 'Undangan dikirim ke '.count($penerima).' peserta.');
    }
}
