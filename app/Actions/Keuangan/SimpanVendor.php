<?php

namespace App\Actions\Keuangan;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Vendor;
use Illuminate\Validation\Rule;

/**
 * Tambah/ubah data vendor/pemasok (SPEC §6.11). R1.
 *
 * Input: id?, kode, nama, kategori?, kontak?, telepon?, alamat?, npwp?, is_aktif?
 */
final class SimpanVendor extends Action
{
    use MengubahModel;

    private const KOLOM = ['kode', 'nama', 'kategori', 'kontak', 'telepon', 'alamat', 'npwp', 'is_aktif'];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan vendor';
    }

    public function permission(): string
    {
        return 'keuangan.akun';
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['nullable', 'integer', 'exists:vendor,id'],
            'kode' => ['required', 'string', 'max:20', Rule::unique('vendor', 'kode')->ignore(self::id($input, 'id'))],
            'nama' => ['required', 'string', 'max:150'],
            'kategori' => ['nullable', 'string', 'max:50'],
            'kontak' => ['nullable', 'string', 'max:100'],
            'telepon' => ['nullable', 'string', 'max:20'],
            'alamat' => ['nullable', 'string', 'max:255'],
            'npwp' => ['nullable', 'string', 'max:30'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(self::KOLOM));
        $data['is_aktif'] = (bool) ($input['is_aktif'] ?? true);
        $id = self::id($input, 'id');

        if ($id === null) {
            $vendor = Vendor::query()->create($data);

            return ActionResult::ok(data: ['id' => $vendor->id], subject: $vendor, before: [], after: $this->nilaiModel($vendor, self::KOLOM), message: 'Vendor ditambahkan.');
        }

        $vendor = Vendor::query()->findOrFail($id);
        [$before, $after] = $this->ubahModel($vendor, $data);

        return ActionResult::ok(data: ['id' => $vendor->id], subject: $vendor, before: $before, after: $after, message: 'Vendor disimpan.');
    }
}
