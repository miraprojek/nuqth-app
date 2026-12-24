<?php

namespace App\Actions\Mutu;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusSop;
use App\Models\Sop;
use App\Models\SopKonfirmasi;
use App\Models\SopVersi;
use App\Queries\Organisasi\SopPegawai;

/** Pegawai menyatakan sudah membaca dan memahami versi SOP yang berlaku, untuk dirinya sendiri; ulangan tidak mengubah apa pun (D-222). R1. */
final class KonfirmasiSop extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Konfirmasi pemahaman SOP';
    }

    public function permission(): string
    {
        return 'organisasi.view';
    }

    public function rules(array $input): array
    {
        return ['sop_versi_id' => ['required', 'integer', 'exists:sop_versi,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $pegawai = SopPegawai::milik($actor->userId);

        if ($pegawai === null) {
            return ActionResult::rejected('Akun Anda tidak terhubung dengan data pegawai aktif.');
        }

        $v = SopVersi::query()->findOrFail((int) $input['sop_versi_id']);
        $s = Sop::query()->withoutGlobalScope('unit')->lockForUpdate()->findOrFail($v->sop_id);

        if ($s->status !== StatusSop::Berlaku || $s->versi_berlaku !== $v->versi) {
            return ActionResult::rejected("SOP {$s->kode} versi {$v->versi} sudah tidak berlaku. Muat ulang halaman dan baca versi terbarunya.");
        }

        if (! SopPegawai::untuk($pegawai)->whereKey($s->id)->exists()) {
            return ActionResult::rejected("SOP {$s->kode} tidak ditujukan untuk Anda.");
        }

        $k = SopKonfirmasi::query()->firstOrCreate(['sop_versi_id' => $v->id, 'pegawai_id' => $pegawai->id], ['dikonfirmasi_at' => now()]);

        if (! $k->wasRecentlyCreated) {
            return ActionResult::ok(data: ['id' => $k->id], before: [], after: [], message: "SOP {$s->kode} sudah Anda konfirmasi sebelumnya.");
        }

        return ActionResult::ok(data: ['id' => $k->id], subject: $k, before: [], after: ['sop' => $s->kode, 'versi' => $v->versi, 'pegawai_id' => $pegawai->id],
            message: "Terima kasih. SOP {$s->kode} versi {$v->versi} tercatat sudah dibaca dan dipahami.");
    }
}
