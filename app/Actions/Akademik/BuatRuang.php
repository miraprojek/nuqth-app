<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Ruang;

/** Menambah ruang belajar (SPEC §6.1 Jadwal: deteksi bentrok ruang). R2. */
final class BuatRuang extends Action
{
    use AturanRuang, CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Tambah ruang';
    }

    public function permission(): string
    {
        return 'ruang.create';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, ['unit_id' => $input['unit_id'] ?? null]);
    }

    public function rules(array $input): array
    {
        return $this->aturanRuang(null);
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ruang = Ruang::query()->create($input);

        return ActionResult::ok(
            data: ['id' => $ruang->id],
            subject: $ruang,
            before: [],
            after: $this->nilaiModel($ruang, Ruang::KOLOM),
            message: "Ruang {$ruang->nama} ditambahkan.",
        );
    }
}
