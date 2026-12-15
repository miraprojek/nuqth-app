<?php

namespace App\Actions\Bk;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisPoin;
use App\Enums\TingkatPelanggaran;
use App\Models\KategoriPoin;
use Illuminate\Validation\Rule;

/**
 * Menambah kategori poin pelanggaran/prestasi (SPEC §6.7 BK). unit_id kosong = berlaku semua unit. R1.
 *
 * Input: unit_id?, kode, nama, jenis, tingkat?, poin, is_aktif?.
 */
final class BuatKategoriPoin extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tambah kategori poin';
    }

    public function permission(): string
    {
        return 'bk.kategori';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        // Kategori lintas unit hanya untuk pemegang akses semua unit.
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, ['unit_id' => $input['unit_id'] ?? null]);
    }

    public function rules(array $input): array
    {
        return [
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'kode' => ['required', 'string', 'max:20', Rule::unique('pelanggaran_kategori', 'kode')->where('unit_id', $input['unit_id'] ?? null)],
            'nama' => ['required', 'string', 'max:150'],
            'jenis' => ['required', Rule::enum(JenisPoin::class)],
            'tingkat' => ['nullable', Rule::enum(TingkatPelanggaran::class)],
            'poin' => ['required', 'integer', 'min:1', 'max:500'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kategori = KategoriPoin::query()->create([
            'unit_id' => $input['unit_id'] ?? null,
            'kode' => mb_strtoupper(trim((string) $input['kode'])),
            'nama' => trim((string) $input['nama']),
            'jenis' => $input['jenis'],
            'tingkat' => $input['jenis'] === JenisPoin::Pelanggaran->value ? ($input['tingkat'] ?? null) : null,
            'poin' => (int) $input['poin'],
            'is_aktif' => (bool) ($input['is_aktif'] ?? true),
        ]);

        return ActionResult::ok(
            data: ['id' => $kategori->id],
            subject: $kategori,
            before: [],
            after: $this->nilaiModel($kategori, KategoriPoin::KOLOM),
            message: "Kategori {$kategori->nama} ditambahkan.",
        );
    }
}
