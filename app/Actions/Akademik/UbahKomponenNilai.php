<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\KomponenNilai;
use Illuminate\Validation\Rule;

/**
 * Mengubah komponen nilai. Nilai yang sudah final tidak terpengaruh karena bobotnya disimpan
 * sebagai snapshot saat finalisasi (D-055). R2.
 */
final class UbahKomponenNilai extends Action
{
    use AturanKomponenNilai, CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Ubah komponen nilai';
    }

    public function permission(): string
    {
        return 'komponen_nilai.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input)
            && $this->bolehUnitTarget($actor, KomponenNilai::class, self::id($input, 'komponen_nilai_id'))
            && $this->bolehUnitInput($actor, ['unit_id' => $input['unit_id'] ?? null]);
    }

    public function prepare(array $input): array
    {
        $id = self::id($input, 'komponen_nilai_id');

        $lama = $id === null ? null : KomponenNilai::query()->withoutGlobalScopes()->find($id);

        // Ubah sebagian: kolom yang tidak dikirim memakai nilai lama.
        if ($lama !== null) {
            foreach (KomponenNilai::KOLOM as $kolom) {
                if (! array_key_exists($kolom, $input)) {
                    $input[$kolom] = $lama->getAttribute($kolom);
                }
            }
        }

        return $input;
    }

    public function rules(array $input): array
    {
        $id = self::id($input, 'komponen_nilai_id');

        return [
            'komponen_nilai_id' => ['required', 'integer', Rule::exists('komponen_nilai', 'id')->whereNull('deleted_at')],
            ...$this->aturanKomponen(self::id($input, 'unit_id'), $id),
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $komponen = KomponenNilai::query()->withoutGlobalScopes()->findOrFail($input['komponen_nilai_id']);
        unset($input['komponen_nilai_id'], $input['unit_id']);

        if (array_key_exists('berlaku_untuk', $input)) {
            $input['berlaku_untuk'] = ($input['berlaku_untuk'] ?? []) === [] ? null : array_values($input['berlaku_untuk']);
        }

        [$before, $after] = $this->ubahModel($komponen, $input);

        if ($after === []) {
            return ActionResult::ok(data: ['id' => $komponen->id], before: [], after: [], warnings: ['Tidak ada perubahan.']);
        }

        return ActionResult::ok(
            data: ['id' => $komponen->id],
            subject: $komponen,
            before: $before,
            after: $after,
            message: "Komponen {$komponen->nama} diperbarui.",
        );
    }
}
