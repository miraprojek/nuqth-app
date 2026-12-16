<?php

namespace App\Actions\Mutu;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\TahapSpmi;
use App\Models\SpmiSiklus;

/** Siklus mutu SPMI (standar & target), dimulai di tahap Penetapan (SPEC §6.9). R1. */
final class SimpanSiklusSpmi extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan siklus SPMI';
    }

    public function permission(): string
    {
        return 'mutu.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input)
            && $this->bolehUnitTarget($actor, SpmiSiklus::class, self::id($input, 'spmi_siklus_id'));
    }

    public function rules(array $input): array
    {
        return [
            'spmi_siklus_id' => ['nullable', 'integer', 'exists:spmi_siklus,id'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'tahun' => ['required', 'integer', 'min:2000', 'max:2100'],
            'standar' => ['required', 'string', 'max:191'],
            'target' => ['required', 'string', 'max:500'],
            'pj_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(['unit_id', 'tahun', 'standar', 'target', 'pj_user_id']));

        if (isset($input['spmi_siklus_id'])) {
            $s = SpmiSiklus::query()->findOrFail((int) $input['spmi_siklus_id']);
            [$before, $after] = $this->ubahModel($s, $data);

            return ActionResult::ok(data: ['id' => $s->id], subject: $s, before: $before, after: $after, message: 'Siklus SPMI diperbarui.');
        }

        $s = SpmiSiklus::query()->create([...$data, 'tahap' => TahapSpmi::Penetapan, 'catatan_tahap' => []]);

        return ActionResult::ok(data: ['id' => $s->id], subject: $s, before: [], after: ['standar' => $s->standar], message: 'Siklus SPMI dimulai di tahap Penetapan.');
    }
}
