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

/**
 * Menambah kamar pada gedung asrama beserta musyrif penanggung jawab. R1.
 *
 * Input: asrama_gedung_id, nama, lantai?, kapasitas, musyrif_id?, is_aktif?.
 */
final class BuatKamar extends Action
{
    use CakupanAsrama, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tambah kamar asrama';
    }

    public function permission(): string
    {
        return 'asrama.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehGedung($actor, self::id($input, 'asrama_gedung_id'));
    }

    public function rules(array $input): array
    {
        return [
            'asrama_gedung_id' => ['required', 'integer', 'exists:asrama_gedung,id,deleted_at,NULL'],
            'nama' => ['required', 'string', 'max:50', Rule::unique('kamar', 'nama')->where('asrama_gedung_id', $input['asrama_gedung_id'] ?? 0)],
            'lantai' => ['nullable', 'string', 'max:10'],
            'kapasitas' => ['required', 'integer', 'min:1', 'max:100'],
            'musyrif_id' => ['nullable', 'integer', 'exists:pegawai,id,deleted_at,NULL'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kamar = Kamar::query()->create([
            'asrama_gedung_id' => (int) $input['asrama_gedung_id'],
            'nama' => trim((string) $input['nama']),
            'lantai' => ($input['lantai'] ?? null) ?: null,
            'kapasitas' => (int) $input['kapasitas'],
            'musyrif_id' => $input['musyrif_id'] ?? null,
            'is_aktif' => (bool) ($input['is_aktif'] ?? true),
        ]);

        return ActionResult::ok(data: ['id' => $kamar->id], subject: $kamar, before: [], after: $this->nilaiModel($kamar, Kamar::KOLOM), message: "Kamar {$kamar->nama} ditambahkan.");
    }
}
