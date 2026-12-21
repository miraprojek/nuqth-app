<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Mapel;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/** Mengubah mata pelajaran (unit tidak dapat dipindah). R2. */
final class UbahMapel extends Action
{
    use AturanMapel, CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Ubah mata pelajaran';
    }

    public function permission(): string
    {
        return 'mapel.update';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Mapel::class, self::id($input, 'mapel_id'));
    }

    public function prepare(array $input): array
    {
        $id = self::id($input, 'mapel_id');
        $mapel = $id === null ? null : Mapel::query()->withoutGlobalScopes()->find($id);

        // Unit mengikuti data tersimpan: mapel tidak dipindah antar-unit.
        if ($mapel !== null) {
            $input['unit_id'] = $mapel->unit_id;
        }

        return $input;
    }

    public function rules(array $input): array
    {
        return [
            'mapel_id' => ['required', 'integer', Rule::exists('mapel', 'id')->whereNull('deleted_at')],
            ...$this->aturanMapel(self::id($input, 'unit_id'), self::id($input, 'mapel_id')),
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $mapel = Mapel::query()->findOrFail($input['mapel_id']);
        $this->pastikanRumpun((clone $mapel)->fill(Arr::except($input, ['mapel_id', 'unit_id'])));
        [$before, $after] = $this->ubahModel($mapel, Arr::except($input, ['mapel_id', 'unit_id']));

        return ActionResult::ok(
            data: ['id' => $mapel->id],
            subject: $after === [] ? null : $mapel,
            before: $before,
            after: $after,
            warnings: $after === [] ? ['Tidak ada perubahan.'] : [],
        );
    }
}
