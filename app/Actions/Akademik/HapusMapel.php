<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Mapel;
use App\Models\MapelKelas;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Menghapus (soft delete) mapel yang belum dipakai kelas mana pun. R3. */
final class HapusMapel extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Hapus mata pelajaran';
    }

    public function permission(): string
    {
        return 'mapel.delete';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Mapel::class, self::id($input, 'mapel_id'));
    }

    public function rules(array $input): array
    {
        return ['mapel_id' => ['required', 'integer', Rule::exists('mapel', 'id')->whereNull('deleted_at')]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $mapel = Mapel::query()->findOrFail($input['mapel_id']);

        if (MapelKelas::withoutGlobalScopes()->where('mapel_id', $mapel->id)->exists()) {
            throw ValidationException::withMessages(['mapel_id' => 'Mata pelajaran masih diajarkan di kelas. Lepaskan dari kelas lebih dulu.']);
        }

        $before = $this->nilaiModel($mapel, Mapel::KOLOM);
        $mapel->delete();

        return ActionResult::ok(
            data: ['id' => $mapel->id],
            subject: $mapel,
            before: $before,
            after: ['deleted_at' => now()->toDateTimeString()],
            message: "Mata pelajaran {$mapel->nama} dihapus.",
        );
    }
}
