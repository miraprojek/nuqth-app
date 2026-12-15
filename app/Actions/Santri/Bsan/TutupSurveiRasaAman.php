<?php

namespace App\Actions\Santri\Bsan;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\SurveiAman;

/**
 * Menutup survei rasa aman (tidak menerima jawaban lagi). R1.
 *
 * Input: id.
 */
final class TutupSurveiRasaAman extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tutup survei rasa aman';
    }

    public function permission(): string
    {
        return 'bsan.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $s = SurveiAman::query()->withoutGlobalScopes(['unit', 'kelas'])->find(self::id($input, 'id'));

        return parent::authorize($actor, $input) && ($s === null || $s->unit_id === null || $this->bolehUnitTarget($actor, SurveiAman::class, $s->id));
    }

    public function rules(array $input): array
    {
        return ['id' => ['required', 'integer', 'exists:survei_aman,id,deleted_at,NULL']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $s = SurveiAman::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['id']);
        [$before, $after] = $this->ubahModel($s, ['status' => 'ditutup']);

        return ActionResult::ok(data: ['id' => $s->id], subject: $s, before: $before, after: $after, message: "Survei \"{$s->judul}\" ditutup.");
    }
}
