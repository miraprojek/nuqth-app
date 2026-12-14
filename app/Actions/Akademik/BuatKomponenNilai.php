<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\KomponenNilai;

/** Menambah komponen nilai unit (harian, PTS, PAS, hafalan, …) beserta bobotnya (SPEC §6.3). R2. */
final class BuatKomponenNilai extends Action
{
    use AturanKomponenNilai, CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Tambah komponen nilai';
    }

    public function permission(): string
    {
        return 'komponen_nilai.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, ['unit_id' => $input['unit_id'] ?? null]);
    }

    public function rules(array $input): array
    {
        return $this->aturanKomponen(self::id($input, 'unit_id'), null);
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $input['berlaku_untuk'] = ($input['berlaku_untuk'] ?? []) === [] ? null : array_values($input['berlaku_untuk']);
        $komponen = KomponenNilai::query()->create($input);

        return ActionResult::ok(
            data: ['id' => $komponen->id],
            subject: $komponen,
            before: [],
            after: $this->nilaiModel($komponen, KomponenNilai::KOLOM),
            message: "Komponen {$komponen->nama} ditambahkan.",
        );
    }
}
