<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Mapel;

/** Menambah mata pelajaran diniyah/umum (SPEC §6.1). R2. */
final class BuatMapel extends Action
{
    use AturanMapel, CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Tambah mata pelajaran';
    }

    public function permission(): string
    {
        return 'mapel.create';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, ['unit_id' => $input['unit_id'] ?? null]);
    }

    public function rules(array $input): array
    {
        return $this->aturanMapel(self::id($input, 'unit_id'), null);
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $mapel = Mapel::query()->create($input);
        $this->pastikanRumpun($mapel);

        return ActionResult::ok(
            data: ['id' => $mapel->id],
            subject: $mapel,
            before: [],
            after: $this->nilaiModel($mapel, Mapel::KOLOM),
            message: "Mata pelajaran {$mapel->nama} ditambahkan.",
        );
    }
}
