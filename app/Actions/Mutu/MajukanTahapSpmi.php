<?php

namespace App\Actions\Mutu;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\SpmiSiklus;

/**
 * Tutup tahap SPMI yang berjalan dengan catatan, lalu maju ke tahap berikutnya
 * (Penetapan → Pelaksanaan → Evaluasi → Pengendalian → Peningkatan → Selesai). R1.
 */
final class MajukanTahapSpmi extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Majukan tahap SPMI';
    }

    public function permission(): string
    {
        return 'mutu.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, SpmiSiklus::class, self::id($input, 'spmi_siklus_id'));
    }

    public function rules(array $input): array
    {
        return [
            'spmi_siklus_id' => ['required', 'integer', 'exists:spmi_siklus,id'],
            'catatan' => ['required', 'string', 'max:1000'],
            'capaian' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $s = SpmiSiklus::query()->lockForUpdate()->findOrFail((int) $input['spmi_siklus_id']);
        $lama = $s->tahap;
        $baru = $lama->berikutnya();
        if ($baru === null) {
            return ActionResult::rejected('Siklus ini sudah selesai.');
        }

        $catatan = (array) $s->catatan_tahap;
        $catatan[$lama->value] = ['catatan' => $input['catatan'], 'tanggal' => today()->toDateString(), 'oleh' => $actor->userId];
        $s->forceFill(['tahap' => $baru, 'catatan_tahap' => $catatan, 'capaian' => $input['capaian'] ?? $s->capaian])->save();

        return ActionResult::ok(data: ['id' => $s->id, 'tahap' => $baru->value], subject: $s, before: ['tahap' => $lama->value], after: ['tahap' => $baru->value],
            message: 'Tahap '.$lama->getLabel().' ditutup; siklus kini di tahap '.$baru->getLabel().'.');
    }
}
