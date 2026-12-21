<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\ModeIntegrasi;
use App\Enums\RumpunMapel;
use App\Models\Mapel;
use App\Models\MapelIntegrasi;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pemetaan mapel tumpang tindih & terintegrasi (Tahap 12B, D-139). R1.
 *
 * Input: mapel_id, tahun_ajaran ("2026/2027"), mode, induk_ids[] (kosong = lepaskan semua).
 */
final class AturIntegrasiMapel extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Atur integrasi mapel';
    }

    public function permission(): string
    {
        return 'mapel.update';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Mapel::class, self::id($input, 'mapel_id'));
    }

    public function rules(array $input): array
    {
        return [
            'mapel_id' => ['required', 'integer', Rule::exists('mapel', 'id')->whereNull('deleted_at')],
            'tahun_ajaran' => ['required', 'regex:/^\d{4}\/\d{4}$/'],
            'mode' => ['required', Rule::enum(ModeIntegrasi::class)],
            'induk_ids' => ['present', 'array', 'max:10'],
            'induk_ids.*' => ['integer', 'distinct', 'different:mapel_id', Rule::exists('mapel', 'id')->whereNull('deleted_at')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $mapel = Mapel::query()->withoutGlobalScopes()->findOrFail($input['mapel_id']);
        $mode = $input['mode'] instanceof ModeIntegrasi ? $input['mode'] : ModeIntegrasi::from((string) $input['mode']);
        $indukIds = array_values(array_map('intval', $input['induk_ids']));

        foreach (Mapel::query()->withoutGlobalScopes()->whereIn('id', $indukIds)->get() as $induk) {
            $salah = match ($mode) {
                ModeIntegrasi::NilaiRujukan => $mapel->rumpun !== RumpunMapel::KepesantrenanTmi || $induk->rumpun !== RumpunMapel::UmumTerintegrasi
                    ? 'Nilai rujukan hanya dari mapel umum (rombel formal) ke mapel pondok.' : null,
                ModeIntegrasi::Terintegrasi => $induk->rumpun->tipeRombel() !== $mapel->rumpun->tipeRombel()
                    ? 'Mapel terintegrasi harus menumpang ke mapel jalur yang sama.' : ($mapel->bobot_sks !== 0 ? 'Mapel terintegrasi harus berbobot 0 SKS.' : null),
            };

            if ($salah !== null) {
                throw ValidationException::withMessages(['induk_ids' => "{$induk->nama}: {$salah}"]);
            }
        }

        $lama = MapelIntegrasi::query()->where('mapel_id', $mapel->id)->where('tahun_ajaran', $input['tahun_ajaran'])->get();
        $before = ['mode' => $lama->first()?->mode->value, 'induk_ids' => $lama->pluck('mapel_induk_id')->sort()->values()->all()];
        $after = ['mode' => $indukIds === [] ? null : $mode->value, 'induk_ids' => collect($indukIds)->sort()->values()->all()];

        if ($before === $after) {
            return ActionResult::ok(data: ['mapel_id' => $mapel->id], before: [], after: [], warnings: ['Tidak ada perubahan.']);
        }

        MapelIntegrasi::query()->where('mapel_id', $mapel->id)->where('tahun_ajaran', $input['tahun_ajaran'])->whereNotIn('mapel_induk_id', $indukIds)->delete();

        foreach ($indukIds as $id) {
            MapelIntegrasi::query()->updateOrCreate(['mapel_id' => $mapel->id, 'mapel_induk_id' => $id, 'tahun_ajaran' => $input['tahun_ajaran']], ['mode' => $mode]);
        }

        return ActionResult::ok(
            data: ['mapel_id' => $mapel->id],
            subject: $mapel,
            before: [...$before, 'tahun_ajaran' => $input['tahun_ajaran']],
            after: [...$after, 'tahun_ajaran' => $input['tahun_ajaran']],
            message: $indukIds === [] ? "Integrasi {$mapel->nama} dilepas." : "Integrasi {$mapel->nama} tersimpan.",
        );
    }
}
