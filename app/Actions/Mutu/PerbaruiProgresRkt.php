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
use Illuminate\Validation\Rule;

/**
 * Perbarui progres program RKT (0–100), realisasi anggaran & status. Progres 100 menandai Selesai.
 * Pemegang mutu.kelola atau PJ program itu sendiri boleh memperbarui (SPEC §6.9). R1.
 */
final class PerbaruiProgresRkt extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Perbarui progres RKT';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $id = self::id($input, 'rkt_program_id');
        if ($actor->can('mutu.kelola')) {
            return $this->bolehUnitTarget($actor, RktProgram::class, $id);
        }

        return $id !== null && $actor->userId !== null
            && RktProgram::query()->withoutGlobalScopes()->whereKey($id)->where('pj_user_id', $actor->userId)->exists();
    }

    public function rules(array $input): array
    {
        return [
            'rkt_program_id' => ['required', 'integer', 'exists:rkt_program,id'],
            'progres' => ['required', 'integer', 'min:0', 'max:100'],
            'realisasi' => ['nullable', 'integer', 'min:0'],
            'status' => ['nullable', Rule::enum(StatusRkt::class)],
            'catatan' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = RktProgram::query()->withoutGlobalScopes()->findOrFail((int) $input['rkt_program_id']);
        $progres = (int) $input['progres'];
        $status = isset($input['status']) ? StatusRkt::from((string) $input['status'])
            : ($progres >= 100 ? StatusRkt::Selesai : ($progres > 0 ? StatusRkt::Berjalan : $p->status));

        [$before, $after] = $this->ubahModel($p, array_filter([
            'progres' => $progres, 'status' => $status, 'realisasi' => isset($input['realisasi']) ? (int) $input['realisasi'] : null,
            'catatan' => $input['catatan'] ?? null,
        ], fn (mixed $v): bool => $v !== null));

        return ActionResult::ok(data: ['id' => $p->id], subject: $p, before: $before, after: $after, message: 'Progres "'.$p->nama.'" '.$progres.'% · '.$status->getLabel().'.');
    }
}
