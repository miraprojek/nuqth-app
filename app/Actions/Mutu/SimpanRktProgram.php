<?php

namespace App\Actions\Mutu;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusRkt;
use App\Models\RktProgram;
use App\Mutu\Bidang;

/** Program Rencana Kerja Tahunan: bidang, PJ, anggaran (rupiah bulat), jadwal & indikator (SPEC §6.9). R1. */
final class SimpanRktProgram extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan program RKT';
    }

    public function permission(): string
    {
        return 'mutu.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input)
            && $this->bolehUnitTarget($actor, RktProgram::class, self::id($input, 'rkt_program_id'));
    }

    public function rules(array $input): array
    {
        return [
            'rkt_program_id' => ['nullable', 'integer', 'exists:rkt_program,id'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'tahun' => ['required', 'integer', 'min:2000', 'max:2100'],
            'bidang' => ['required', Bidang::aturan()],
            'nama' => ['required', 'string', 'max:191'],
            'indikator' => ['nullable', 'string', 'max:500'],
            'pj_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'anggaran' => ['nullable', 'integer', 'min:0'],
            'mulai' => ['nullable', 'date_format:Y-m-d'],
            'selesai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:mulai'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(['unit_id', 'tahun', 'bidang', 'nama', 'indikator', 'pj_user_id', 'mulai', 'selesai', 'catatan']));
        $data['anggaran'] = (int) ($input['anggaran'] ?? 0);

        if (isset($input['rkt_program_id'])) {
            $p = RktProgram::query()->findOrFail((int) $input['rkt_program_id']);
            [$before, $after] = $this->ubahModel($p, $data);

            return ActionResult::ok(data: ['id' => $p->id], subject: $p, before: $before, after: $after, message: 'Program RKT diperbarui.');
        }

        $p = RktProgram::query()->create([...$data, 'status' => StatusRkt::Rencana, 'progres' => 0, 'realisasi' => 0]);

        return ActionResult::ok(data: ['id' => $p->id], subject: $p, before: [], after: ['nama' => $p->nama, 'anggaran' => $p->anggaran], message: 'Program RKT ditambahkan.');
    }
}
