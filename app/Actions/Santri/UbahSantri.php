<?php

namespace App\Actions\Santri;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusSantri;
use App\Models\Santri;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Mengubah biodata santri. Unit tidak berubah di sini (pakai Mutasi pindah unit);
 * status hanya aktif ↔ cuti (keluar/lulus lewat Mutasi & Kenaikan Kelas). R2.
 */
final class UbahSantri extends Action
{
    use AturanSantri, CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Ubah data '.mb_strtolower(istilah('santri'));
    }

    public function permission(): string
    {
        return 'santri.update';
    }

    public function prepare(array $input): array
    {
        $input = $this->normalkanSantri($input);
        $id = self::id($input, 'santri_id');
        $santri = $id === null ? null : Santri::query()->withoutGlobalScopes()->find($id);

        if ($santri !== null) {
            $input['unit_id'] = $santri->unit_id;
            // Ubah sebagian: kolom wajib yang tidak dikirim memakai nilai sekarang.
            $input += ['nis' => $santri->nis, 'nama' => $santri->nama, 'jk' => $santri->jk->value];
        }

        return $input;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input)
            && $this->bolehUnitTarget($actor, Santri::class, self::id($input, 'santri_id'))
            && $this->bolehKolomRahasia($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', Rule::exists('santri', 'id')->whereNull('deleted_at')],
            ...$this->aturanSantri(self::id($input, 'unit_id'), self::id($input, 'santri_id')),
            'status' => ['sometimes', Rule::in([StatusSantri::Aktif->value, StatusSantri::Cuti->value])],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes()->findOrFail($input['santri_id']);

        if (isset($input['status']) && $input['status'] !== $santri->status->value
            && ! in_array($santri->status, [StatusSantri::Aktif, StatusSantri::Cuti], true)) {
            throw ValidationException::withMessages(['status' => "Status {$santri->status->getLabel()} hanya dapat diubah lewat Mutasi."]);
        }

        $rahasiaLama = ['nik' => $santri->nik, 'catatan_kesehatan_terbatas' => $santri->catatan_kesehatan_terbatas];
        [$before, $after] = $this->ubahModel($santri, Arr::except($input, ['santri_id', 'unit_id']));
        unset($before['nik_hash'], $after['nik_hash']);

        foreach (self::kolomRahasiaSantri() as $key) {
            if (array_key_exists($key, $after)) {
                // Hanya tandai berubah; nilai lama/baru tidak pernah masuk audit.
                $before[$key] = $rahasiaLama[$key] === null ? null : 'diisi';
                $after[$key] = $santri->getAttribute($key) === null ? null : 'diisi (baru)';
            }
        }

        return ActionResult::ok(
            data: ['id' => $santri->id, 'changed' => array_keys($after)],
            subject: $after === [] ? null : $santri,
            before: $before,
            after: $after,
            warnings: $after === [] ? ['Tidak ada perubahan.'] : [],
        );
    }
}
