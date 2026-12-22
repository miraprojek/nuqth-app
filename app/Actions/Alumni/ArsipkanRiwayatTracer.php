<?php

namespace App\Actions\Alumni;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\TracerStudy;

/** Mengarsipkan satu riwayat alumni (soft delete, Tahap 12D-2). R1. */
final class ArsipkanRiwayatTracer extends Action
{
    use MilikAlumni;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Arsipkan riwayat alumni';
    }

    public function feature(): string
    {
        return 'alumni';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->isSystem() || $actor->can('alumni.kelola') || ($actor->can('portal.tracer') && $this->alumniSendiri($actor, TracerStudy::query()->whereKey(self::id($input, 'riwayat_id'))->value('alumni_id')));
    }

    public function rules(array $input): array
    {
        return ['riwayat_id' => ['required', 'integer', 'exists:tracer_study,id,deleted_at,NULL']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $r = TracerStudy::query()->findOrFail((int) $input['riwayat_id']);
        $r->delete();

        return ActionResult::ok(data: ['id' => $r->id], subject: $r, before: ['instansi' => $r->instansi], after: ['diarsipkan' => true], message: 'Riwayat diarsipkan.');
    }
}
