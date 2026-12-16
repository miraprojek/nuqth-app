<?php

namespace App\Actions\Mutu;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusSop;
use App\Models\Sop;
use App\Mutu\Bidang;
use Illuminate\Validation\Rule;

/** Tambah/ubah identitas SOP (kode, judul, bidang, pemilik) atau mencabutnya. Isi berversi lewat TerbitkanVersiSop (SPEC §6.9). R1. */
final class SimpanSop extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan SOP';
    }

    public function permission(): string
    {
        return 'mutu.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input)
            && $this->bolehUnitTarget($actor, Sop::class, self::id($input, 'sop_id'));
    }

    public function rules(array $input): array
    {
        return [
            'sop_id' => ['nullable', 'integer', 'exists:sop,id'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'kode' => ['required', 'string', 'max:30', Rule::unique('sop', 'kode')->ignore($input['sop_id'] ?? null)],
            'judul' => ['required', 'string', 'max:191'],
            'bidang' => ['required', Bidang::aturan()],
            'pemilik_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'cabut' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(['unit_id', 'kode', 'judul', 'bidang', 'pemilik_user_id']));

        if (isset($input['sop_id'])) {
            $s = Sop::query()->findOrFail((int) $input['sop_id']);
            if ((bool) ($input['cabut'] ?? false)) {
                $data['status'] = StatusSop::Dicabut;
            }
            [$before, $after] = $this->ubahModel($s, $data);

            return ActionResult::ok(data: ['id' => $s->id], subject: $s, before: $before, after: $after, message: 'SOP '.$s->kode.' diperbarui.');
        }

        $s = Sop::query()->create([...$data, 'status' => StatusSop::Draf]);

        return ActionResult::ok(data: ['id' => $s->id], subject: $s, before: [], after: ['kode' => $s->kode, 'judul' => $s->judul],
            message: 'SOP '.$s->kode.' dibuat sebagai draf. Terbitkan versi pertama agar berlaku.');
    }
}
