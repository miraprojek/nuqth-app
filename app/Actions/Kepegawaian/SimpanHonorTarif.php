<?php

namespace App\Actions\Kepegawaian;

use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKepegawaian;
use App\Models\HonorTarif;
use Illuminate\Validation\Rule;

/**
 * Tambah tarif honor mengajar per jam (berlaku mulai tanggal; tarif lama tetap untuk riwayat). Prioritas:
 * pegawai > status kepegawaian > unit > umum. R2.
 *
 * Input: tarif_per_jam, berlaku_mulai, unit_id?, pegawai_id?, status_kepegawaian?, keterangan?
 */
final class SimpanHonorTarif extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Simpan tarif honor mengajar';
    }

    public function permission(): string
    {
        return 'gaji.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'tarif_per_jam' => ['required', 'integer', 'min:0', 'max:10000000'],
            'berlaku_mulai' => ['required', 'date_format:Y-m-d'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'pegawai_id' => ['nullable', 'integer', 'exists:pegawai,id'],
            'status_kepegawaian' => ['nullable', Rule::enum(StatusKepegawaian::class)],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $t = HonorTarif::query()->create(array_intersect_key($input, array_flip(['tarif_per_jam', 'berlaku_mulai', 'unit_id', 'pegawai_id', 'status_kepegawaian', 'keterangan'])));

        return ActionResult::ok(data: ['id' => $t->id], subject: $t, before: [],
            after: ['tarif_per_jam' => $t->tarif_per_jam, 'berlaku_mulai' => $input['berlaku_mulai'], 'pegawai_id' => $t->pegawai_id, 'status_kepegawaian' => $t->status_kepegawaian, 'unit_id' => $t->unit_id],
            message: 'Tarif honor '.Rupiah::format($t->tarif_per_jam).'/jam disimpan.');
    }
}
