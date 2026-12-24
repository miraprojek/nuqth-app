<?php

namespace App\Actions\Organisasi;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusMasaKhidmat;
use App\Models\MasaKhidmat;
use App\Support\AksesUnit;
use Illuminate\Validation\Rule;

/** Tambah atau ubah masa khidmat; masa baru berstatus rencana sampai diaktifkan, dan masa yang selesai tidak diubah lagi (D-220). R1. */
final class SimpanMasaKhidmat extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan masa khidmat';
    }

    public function permission(): string
    {
        return 'organisasi.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $id = self::id($input, 'masa_khidmat_id');

        return parent::authorize($actor, $input)
            && ($id === null ? AksesUnit::boleh($actor, self::id($input, 'unit_id')) : $this->bolehUnitTarget($actor, MasaKhidmat::class, $id));
    }

    public function rules(array $input): array
    {
        return [
            'masa_khidmat_id' => ['nullable', 'integer', Rule::exists('masa_khidmat', 'id')->whereNull('deleted_at')],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'nama' => ['required', 'string', 'max:100'],
            'mulai_at' => ['required', 'date_format:Y-m-d'],
            'selesai_at' => ['required', 'date_format:Y-m-d', 'after:mulai_at'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $id = self::id($input, 'masa_khidmat_id');
        $m = $id === null ? new MasaKhidmat(['unit_id' => self::id($input, 'unit_id'), 'status' => StatusMasaKhidmat::Rencana]) : MasaKhidmat::query()->lockForUpdate()->findOrFail($id);

        if ($m->status === StatusMasaKhidmat::Selesai) {
            return ActionResult::rejected("Masa khidmat {$m->nama} sudah selesai dan tidak bisa diubah.");
        }

        [$before, $after] = $this->ubahModel($m, array_intersect_key($input, array_flip(['nama', 'mulai_at', 'selesai_at'])));

        return ActionResult::ok(data: ['id' => $m->id], subject: $m, before: $id === null ? [] : $before, after: $after, message: "Masa khidmat {$m->nama} disimpan.");
    }
}
