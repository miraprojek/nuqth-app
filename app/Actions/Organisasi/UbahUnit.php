<?php

namespace App\Actions\Organisasi;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Unit;
use App\Support\AksesUnit;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * Mengubah data unit pendidikan (SPEC §6.1). R3.
 */
final class UbahUnit extends Action
{
    use AturanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Ubah unit pendidikan';
    }

    public function permission(): string
    {
        return 'unit.update';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $unitId = is_numeric($input['unit_id'] ?? null) ? (int) $input['unit_id'] : null;

        return parent::authorize($actor, $input) && AksesUnit::boleh($actor, $unitId);
    }

    public function rules(array $input): array
    {
        $id = is_numeric($input['unit_id'] ?? null) ? (int) $input['unit_id'] : null;

        return [
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            ...$this->aturanUnit($id),
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $unit = Unit::query()->findOrFail($input['unit_id']);

        [$before, $after] = $this->ubahModel($unit, Arr::except($input, 'unit_id'));

        return ActionResult::ok(
            data: ['id' => $unit->id, 'changed' => array_keys($after)],
            subject: $after === [] ? null : $unit,
            before: $before,
            after: $after,
            warnings: $after === [] ? ['Tidak ada perubahan.'] : [],
        );
    }
}
