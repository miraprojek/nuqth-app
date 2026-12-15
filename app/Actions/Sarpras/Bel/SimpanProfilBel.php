<?php

namespace App\Actions\Sarpras\Bel;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisProfilBel;
use App\Models\BelProfil;
use Illuminate\Validation\Rule;

/** Tambah/ubah profil bel (reguler/Ramadhan/ujian) per unit. R1. */
final class SimpanProfilBel extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan profil bel';
    }

    public function permission(): string
    {
        return 'bel.kelola';
    }

    public function feature(): string
    {
        return 'bel_digital';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'bel_profil_id' => ['nullable', 'integer', 'exists:bel_profil,id'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'nama' => ['required', 'string', 'max:100'],
            'jenis' => ['required', Rule::enum(JenisProfilBel::class)],
            'berlaku_mulai' => ['nullable', 'date_format:Y-m-d'],
            'berlaku_selesai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:berlaku_mulai'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(['unit_id', 'nama', 'jenis', 'berlaku_mulai', 'berlaku_selesai']));

        if (isset($input['bel_profil_id'])) {
            $p = BelProfil::query()->findOrFail((int) $input['bel_profil_id']);
            [$before, $after] = $this->ubahModel($p, $data);

            return ActionResult::ok(data: ['id' => $p->id], subject: $p, before: $before, after: $after, message: 'Profil bel diperbarui.');
        }

        $p = BelProfil::query()->create([...$data, 'aktif' => false]);

        return ActionResult::ok(data: ['id' => $p->id], subject: $p, before: [], after: ['nama' => $p->nama, 'jenis' => $p->jenis->value], message: 'Profil bel dibuat.');
    }
}
