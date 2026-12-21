<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;

/** Mengarsipkan (soft delete) draf jadwal CBT yang belum pernah dikerjakan. R2. */
final class HapusJadwal extends Action
{
    use KelolaJadwal;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Hapus jadwal CBT';
    }

    public function permission(): string
    {
        return 'ujian.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehJadwal($actor, $input);
    }

    public function rules(array $input): array
    {
        return ['ujian_id' => ['required', 'integer', self::jadwalAda()]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ujian = self::jadwalTerkunci((int) $input['ujian_id']);
        self::pastikanDraf($ujian);
        self::pastikanBelumDikerjakan($ujian);
        $ujian->delete();

        return ActionResult::ok(data: ['id' => $ujian->id], subject: $ujian, before: ['judul' => $ujian->judul], after: ['deleted_at' => now()->toDateTimeString()], message: "Jadwal {$ujian->judul} diarsipkan.");
    }
}
