<?php

namespace App\Actions\Mutu;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\AkreditasiButir;
use Illuminate\Validation\Rule;

/** Butir instrumen akreditasi + skor penilaian mandiri 1–4 (feature flag `akreditasi`, SPEC §6.9). R1. */
final class SimpanButirAkreditasi extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan butir akreditasi';
    }

    public function permission(): string
    {
        return 'mutu.akreditasi';
    }

    public function feature(): string
    {
        return 'akreditasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input)
            && $this->bolehUnitTarget($actor, AkreditasiButir::class, self::id($input, 'akreditasi_butir_id'));
    }

    public function rules(array $input): array
    {
        return [
            'akreditasi_butir_id' => ['nullable', 'integer', 'exists:akreditasi_butir,id'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'standar' => ['required', 'string', 'max:100'],
            'kode' => ['required', 'string', 'max:20', Rule::unique('akreditasi_butir', 'kode')->where('unit_id', $input['unit_id'] ?? null)->ignore($input['akreditasi_butir_id'] ?? null)],
            'uraian' => ['required', 'string', 'max:500'],
            'bobot' => ['nullable', 'integer', 'min:1', 'max:20'],
            'skor' => ['nullable', 'integer', 'min:1', 'max:4'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(['unit_id', 'standar', 'kode', 'uraian', 'skor', 'catatan']));
        $data['bobot'] = (int) ($input['bobot'] ?? 1);

        if (isset($input['akreditasi_butir_id'])) {
            $b = AkreditasiButir::query()->findOrFail((int) $input['akreditasi_butir_id']);
            [$before, $after] = $this->ubahModel($b, $data);

            return ActionResult::ok(data: ['id' => $b->id], subject: $b, before: $before, after: $after, message: 'Butir '.$b->kode.' diperbarui.');
        }

        $b = AkreditasiButir::query()->create($data);

        return ActionResult::ok(data: ['id' => $b->id], subject: $b, before: [], after: ['kode' => $b->kode], message: 'Butir '.$b->kode.' ditambahkan.');
    }
}
