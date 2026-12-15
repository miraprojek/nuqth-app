<?php

namespace App\Actions\Kepegawaian;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\GajiPegawai;
use App\Models\Pegawai;

/**
 * Atur nominal komponen gaji seorang pegawai (rupiah; komponen persen memakai basis poin, 500 = 5%). Komponen yang
 * tidak dikirim dilepas dari pegawai. R2.
 *
 * Input: pegawai_id, komponen: [{gaji_komponen_id, nominal}]
 */
final class AturGajiPegawai extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Atur gaji pegawai';
    }

    public function permission(): string
    {
        return 'gaji.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Pegawai::class, self::id($input, 'pegawai_id'));
    }

    public function rules(array $input): array
    {
        return [
            'pegawai_id' => ['required', 'integer', 'exists:pegawai,id'],
            'komponen' => ['present', 'array'],
            'komponen.*.gaji_komponen_id' => ['required', 'integer', 'distinct', 'exists:gaji_komponen,id'],
            'komponen.*.nominal' => ['required', 'integer', 'min:0', 'max:1000000000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $pegawaiId = (int) $input['pegawai_id'];
        $before = GajiPegawai::query()->where('pegawai_id', $pegawaiId)->pluck('nominal', 'gaji_komponen_id')->all();
        $after = [];

        foreach ((array) $input['komponen'] as $baris) {
            $after[(int) $baris['gaji_komponen_id']] = (int) $baris['nominal'];
        }

        GajiPegawai::query()->where('pegawai_id', $pegawaiId)->whereNotIn('gaji_komponen_id', array_keys($after))->delete();

        foreach ($after as $komponenId => $nominal) {
            GajiPegawai::query()->updateOrCreate(['pegawai_id' => $pegawaiId, 'gaji_komponen_id' => $komponenId], ['nominal' => $nominal]);
        }

        return ActionResult::ok(data: ['pegawai_id' => $pegawaiId, 'komponen' => count($after)], subject: Pegawai::query()->withoutGlobalScopes()->find($pegawaiId),
            before: ['komponen' => $before], after: ['komponen' => $after], message: 'Komponen gaji pegawai disimpan.');
    }
}
