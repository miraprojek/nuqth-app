<?php

namespace App\Actions\Asrama;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisKelamin;
use App\Models\AsramaGedung;
use Illuminate\Validation\Rule;

/**
 * Mengubah data gedung asrama. R1.
 *
 * Input: id, nama?, jk?, keterangan?, is_aktif?.
 */
final class UbahGedungAsrama extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ubah gedung asrama';
    }

    public function permission(): string
    {
        return 'asrama.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, AsramaGedung::class, self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:asrama_gedung,id,deleted_at,NULL'],
            'nama' => ['sometimes', 'string', 'max:100'],
            'jk' => ['sometimes', 'nullable', Rule::enum(JenisKelamin::class)],
            'keterangan' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $gedung = AsramaGedung::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['id']);
        [$before, $after] = $this->ubahModel($gedung, collect($input)->only(['nama', 'jk', 'keterangan', 'is_aktif'])->all());

        return ActionResult::ok(data: ['id' => $gedung->id], subject: $gedung, before: $before, after: $after, message: "Gedung {$gedung->nama} diperbarui.");
    }
}
