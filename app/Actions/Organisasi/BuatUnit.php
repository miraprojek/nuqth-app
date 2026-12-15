<?php

namespace App\Actions\Organisasi;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Unit;

/**
 * Menambah unit pendidikan (SPEC §6.1). R3: struktur organisasi tidak diubah AI agent.
 */
final class BuatUnit extends Action
{
    use AturanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Tambah unit pendidikan';
    }

    public function permission(): string
    {
        return 'unit.create';
    }

    public function rules(array $input): array
    {
        return $this->aturanUnit(null);
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $unit = Unit::query()->create($input);

        return ActionResult::ok(
            data: ['id' => $unit->id, 'kode' => $unit->kode],
            subject: $unit,
            before: [],
            after: $this->nilaiModel($unit, Unit::KOLOM),
            message: "Unit {$unit->nama} dibuat.",
        );
    }
}
