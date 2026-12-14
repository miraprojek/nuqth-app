<?php

namespace App\Actions\Asrama;

use App\Actions\Action;
use App\Actions\Asrama\Concerns\CakupanAsrama;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Kamar;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Mengubah kamar (nama, kapasitas, musyrif). Kapasitas tidak boleh di bawah jumlah penghuni aktif. R1.
 *
 * Input: id, nama?, lantai?, kapasitas?, musyrif_id?, is_aktif?.
 */
final class UbahKamar extends Action
{
    use CakupanAsrama, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ubah kamar asrama';
    }

    public function permission(): string
    {
        return 'asrama.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehKelolaKamar($actor, self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        $kamar = Kamar::query()->find(self::id($input, 'id'));

        return [
            'id' => ['required', 'integer', 'exists:kamar,id,deleted_at,NULL'],
            'nama' => ['sometimes', 'string', 'max:50', Rule::unique('kamar', 'nama')->where('asrama_gedung_id', $kamar === null ? 0 : $kamar->asrama_gedung_id)->ignore($kamar?->id)],
            'lantai' => ['sometimes', 'nullable', 'string', 'max:10'],
            'kapasitas' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'musyrif_id' => ['sometimes', 'nullable', 'integer', 'exists:pegawai,id,deleted_at,NULL'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kamar = Kamar::query()->findOrFail((int) $input['id']);
        $penghuni = $kamar->penghuniAktif()->count();

        if (isset($input['kapasitas']) && (int) $input['kapasitas'] < $penghuni) {
            throw ValidationException::withMessages(['kapasitas' => "Kapasitas tidak boleh di bawah jumlah penghuni aktif ({$penghuni})."]);
        }

        [$before, $after] = $this->ubahModel($kamar, collect($input)->only(['nama', 'lantai', 'kapasitas', 'musyrif_id', 'is_aktif'])->all());

        return ActionResult::ok(data: ['id' => $kamar->id], subject: $kamar, before: $before, after: $after, message: "Kamar {$kamar->nama} diperbarui.");
    }
}
