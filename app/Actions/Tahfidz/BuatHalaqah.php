<?php

namespace App\Actions\Tahfidz;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisHalaqah;
use App\Models\Halaqah;
use Illuminate\Validation\Rule;

/**
 * Membuat halaqah tahfidz/BTQ beserta pembimbingnya (SPEC §6.7). R1.
 *
 * Input: unit_id, nama, jenis, pembimbing_id?, jadwal?, tempat?, kapasitas?, is_aktif?.
 */
final class BuatHalaqah extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Buat halaqah';
    }

    public function permission(): string
    {
        return 'tahfidz.halaqah';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'nama' => ['required', 'string', 'max:100'],
            'jenis' => ['required', Rule::enum(JenisHalaqah::class)],
            'pembimbing_id' => ['nullable', 'integer', 'exists:pegawai,id,deleted_at,NULL'],
            'jadwal' => ['nullable', 'string', 'max:150'],
            'tempat' => ['nullable', 'string', 'max:100'],
            'kapasitas' => ['nullable', 'integer', 'min:1', 'max:60'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $halaqah = Halaqah::query()->create([
            'unit_id' => (int) $input['unit_id'],
            'nama' => trim((string) $input['nama']),
            'jenis' => $input['jenis'],
            'pembimbing_id' => $input['pembimbing_id'] ?? null,
            'jadwal' => ($input['jadwal'] ?? null) ?: null,
            'tempat' => ($input['tempat'] ?? null) ?: null,
            'kapasitas' => (int) ($input['kapasitas'] ?? 15),
            'is_aktif' => (bool) ($input['is_aktif'] ?? true),
        ]);

        return ActionResult::ok(data: ['id' => $halaqah->id], subject: $halaqah, before: [], after: $this->nilaiModel($halaqah, Halaqah::KOLOM), message: "Halaqah {$halaqah->nama} dibuat.");
    }
}
