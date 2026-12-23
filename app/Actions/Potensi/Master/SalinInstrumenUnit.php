<?php

namespace App\Actions\Potensi\Master;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\PotensiInstrumen;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Salin instrumen bawaan (beserta dimensi, butir, band) menjadi milik satu unit supaya bisa disunting tanpa mengubah unit lain. R1. */
final class SalinInstrumenUnit extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Salin instrumen untuk unit';
    }

    public function permission(): string
    {
        return 'potensi.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'instrumen_id' => ['required', 'integer', Rule::exists('potensi_instrumen', 'id')->whereNull('unit_id')->whereNull('deleted_at')],
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $asal = PotensiInstrumen::query()->withoutGlobalScope('unit')->findOrFail($input['instrumen_id']);
        $milikUnit = fn (string $kode): ?PotensiInstrumen => PotensiInstrumen::query()->withoutGlobalScope('unit')->where('unit_id', $input['unit_id'])->where('kode', $kode)->first();

        if ($milikUnit($asal->kode) !== null) {
            throw ValidationException::withMessages(['instrumen_id' => 'Unit ini sudah punya salinan instrumen tersebut.']);
        }

        $acuan = $asal->dimensi_ref_id === null ? null : PotensiInstrumen::query()->withoutGlobalScope('unit')->findOrFail($asal->dimensi_ref_id);
        $salin = fn (Model $m, array $ganti): Model => tap($m->replicate(['created_by', 'updated_by'])->fill($ganti))->save();
        $baru = $asal->replicate(['created_by', 'updated_by'])->fill(['unit_id' => $input['unit_id'], 'dimensi_ref_id' => $acuan === null ? null : ($milikUnit($acuan->kode)->id ?? $acuan->id)]);
        $baru->save();

        foreach ([$asal->dimensi, $asal->butir, $asal->kategori] as $daftar) {
            foreach ($daftar as $m) {
                $salin($m, ['instrumen_id' => $baru->id]);
            }
        }

        return ActionResult::ok(data: ['instrumen_id' => $baru->id], subject: $baru, before: [], after: ['kode' => $baru->kode, 'unit_id' => $baru->unit_id], message: 'Salinan instrumen dibuat untuk unit ini.');
    }
}
