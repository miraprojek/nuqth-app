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
 * Menambah ekstrakurikuler beserta pembinanya. unit_id kosong = lintas unit. R1.
 *
 * Input: unit_id?, nama, bidang, pembina_id?, jadwal?, tempat?, kapasitas?, is_aktif?.
 */
final class BuatEkskul extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tambah ekstrakurikuler';
    }

    public function permission(): string
    {
        return 'ekskul.kelola';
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
            'bidang' => ['required', Rule::in(array_keys(Ekskul::BIDANG))],
            'pembina_id' => ['nullable', 'integer', 'exists:pegawai,id,deleted_at,NULL'],
            'jadwal' => ['nullable', 'string', 'max:150'],
            'tempat' => ['nullable', 'string', 'max:100'],
            'kapasitas' => ['nullable', 'integer', 'min:1', 'max:300'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ekskul = Ekskul::query()->create([
            'unit_id' => $input['unit_id'] ?? null,
            'nama' => trim((string) $input['nama']),
            'bidang' => $input['bidang'],
            'pembina_id' => $input['pembina_id'] ?? null,
            'jadwal' => ($input['jadwal'] ?? null) ?: null,
            'tempat' => ($input['tempat'] ?? null) ?: null,
            'kapasitas' => (int) ($input['kapasitas'] ?? 30),
            'is_aktif' => (bool) ($input['is_aktif'] ?? true),
        ]);

        return ActionResult::ok(data: ['id' => $ekskul->id], subject: $ekskul, before: [], after: $this->nilaiModel($ekskul, Ekskul::KOLOM), message: "Ekskul {$ekskul->nama} ditambahkan.");
    }
}
