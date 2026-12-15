<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\KomponenNilai;
use Illuminate\Validation\Rule;

/** Memasang komponen nilai bawaan (KomponenNilai::BAWAAN) yang belum ada di unit. Idempoten. R2. */
final class PasangKomponenBawaan extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Pasang komponen nilai bawaan';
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
        return ['unit_id' => ['required', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $unitId = (int) $input['unit_id'];
        $ada = KomponenNilai::query()->withoutGlobalScopes()->where('unit_id', $unitId)->pluck('kode')->all();
        $baru = [];

        foreach (KomponenNilai::BAWAAN as $i => $bawaan) {
            if (in_array($bawaan['kode'], $ada, true)) {
                continue;
            }

            KomponenNilai::query()->create([...$bawaan, 'unit_id' => $unitId, 'urutan' => $i + 1, 'is_aktif' => true]);
            $baru[] = $bawaan['kode'];
        }

        if ($baru === []) {
            return ActionResult::ok(data: ['dibuat' => []], before: [], after: [], warnings: ['Semua komponen bawaan sudah ada.']);
        }

        return ActionResult::ok(
            data: ['dibuat' => $baru],
            before: [],
            after: ['unit_id' => $unitId, 'komponen' => $baru],
            message: count($baru).' komponen nilai bawaan dipasang.',
        );
    }
}
