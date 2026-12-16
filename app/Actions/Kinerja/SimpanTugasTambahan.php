<?php

namespace App\Actions\Kinerja;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\TugasTambahan;
use Illuminate\Validation\Rule;

/** Tugas tambahan pegawai (mis. Pembina OSIS, Kepala Lab) dengan SK & jam ekuivalen (SPEC §6.8). R1. */
final class SimpanTugasTambahan extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan tugas tambahan';
    }

    public function permission(): string
    {
        return 'kinerja.tugas';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input)
            && $this->bolehUnitTarget($actor, TugasTambahan::class, self::id($input, 'tugas_tambahan_id'));
    }

    public function rules(array $input): array
    {
        return [
            'tugas_tambahan_id' => ['nullable', 'integer', 'exists:tugas_tambahan,id'],
            'pegawai_id' => ['required', 'integer', Rule::exists('pegawai', 'id')->whereNull('deleted_at')],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'tugas' => ['required', 'string', 'max:150'],
            'nomor_sk' => ['nullable', 'string', 'max:100'],
            'mulai' => ['required', 'date_format:Y-m-d'],
            'selesai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:mulai'],
            'jam_ekuivalen' => ['nullable', 'integer', 'min:0', 'max:40'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(['pegawai_id', 'unit_id', 'tugas', 'nomor_sk', 'mulai', 'selesai', 'keterangan']));
        $data['jam_ekuivalen'] = (int) ($input['jam_ekuivalen'] ?? 0);

        if (isset($input['tugas_tambahan_id'])) {
            $t = TugasTambahan::query()->findOrFail((int) $input['tugas_tambahan_id']);
            [$before, $after] = $this->ubahModel($t, $data);

            return ActionResult::ok(data: ['id' => $t->id], subject: $t, before: $before, after: $after, message: 'Tugas tambahan diperbarui.');
        }

        $t = TugasTambahan::query()->create($data);

        return ActionResult::ok(data: ['id' => $t->id], subject: $t, before: [], after: ['tugas' => $t->tugas, 'pegawai_id' => $t->pegawai_id], message: 'Tugas tambahan dicatat.');
    }
}
