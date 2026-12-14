<?php

namespace App\Actions\Santri\Kesiswaan;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Ekskul;
use Illuminate\Validation\Rule;

/**
 * Mengubah ekstrakurikuler. R1.
 *
 * Input: id, nama?, bidang?, pembina_id?, jadwal?, tempat?, kapasitas?, is_aktif?.
 */
final class UbahEkskul extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ubah ekstrakurikuler';
    }

    public function permission(): string
    {
        return 'ekskul.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Ekskul::class, self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:ekskul,id,deleted_at,NULL'],
            'nama' => ['sometimes', 'string', 'max:100'],
            'bidang' => ['sometimes', Rule::in(array_keys(Ekskul::BIDANG))],
            'pembina_id' => ['sometimes', 'nullable', 'integer', 'exists:pegawai,id,deleted_at,NULL'],
            'jadwal' => ['sometimes', 'nullable', 'string', 'max:150'],
            'tempat' => ['sometimes', 'nullable', 'string', 'max:100'],
            'kapasitas' => ['sometimes', 'integer', 'min:1', 'max:300'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ekskul = Ekskul::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['id']);
        [$before, $after] = $this->ubahModel($ekskul, collect($input)->only(['nama', 'bidang', 'pembina_id', 'jadwal', 'tempat', 'kapasitas', 'is_aktif'])->all());

        return ActionResult::ok(data: ['id' => $ekskul->id], subject: $ekskul, before: $before, after: $after, message: "Ekskul {$ekskul->nama} diperbarui.");
    }
}
