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
 * Menambah gedung asrama (SPEC §6.7). unit_id kosong = gedung bersama lintas unit. R1.
 *
 * Input: unit_id?, nama, jk?, keterangan?, is_aktif?.
 */
final class BuatGedungAsrama extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tambah gedung asrama';
    }

    public function permission(): string
    {
        return 'asrama.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, ['unit_id' => $input['unit_id'] ?? null]);
    }

    public function rules(array $input): array
    {
        return [
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'nama' => ['required', 'string', 'max:100'],
            'jk' => ['nullable', Rule::enum(JenisKelamin::class)],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $gedung = AsramaGedung::query()->create([
            'unit_id' => $input['unit_id'] ?? null,
            'nama' => trim((string) $input['nama']),
            'jk' => $input['jk'] ?? null,
            'keterangan' => ($input['keterangan'] ?? null) ?: null,
            'is_aktif' => (bool) ($input['is_aktif'] ?? true),
        ]);

        return ActionResult::ok(
            data: ['id' => $gedung->id],
            subject: $gedung,
            before: [],
            after: $this->nilaiModel($gedung, AsramaGedung::KOLOM),
            message: "Gedung {$gedung->nama} ditambahkan.",
        );
    }
}
