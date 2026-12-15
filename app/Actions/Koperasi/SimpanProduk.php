<?php

namespace App\Actions\Koperasi;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Produk;
use Illuminate\Validation\Rule;

/**
 * Tambah/ubah barang atau layanan jasa di outlet. Stok & harga pokok tidak diubah di sini (lewat pembelian/opname). R1.
 *
 * Input: id?, outlet_id, kode, nama, satuan?, harga_jual, is_aktif?
 */
final class SimpanProduk extends Action
{
    use MengubahModel;

    private const KOLOM = ['outlet_id', 'kode', 'nama', 'satuan', 'harga_jual', 'is_aktif'];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan produk koperasi';
    }

    public function permission(): string
    {
        return 'koperasi.kelola';
    }

    public function feature(): string
    {
        return 'koperasi';
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['nullable', 'integer', 'exists:produk,id'],
            'outlet_id' => ['required', 'integer', 'exists:outlet,id'],
            'kode' => ['required', 'string', 'max:40', Rule::unique('produk', 'kode')->where('outlet_id', $input['outlet_id'] ?? 0)->ignore(self::id($input, 'id'))],
            'nama' => ['required', 'string', 'max:150'],
            'satuan' => ['nullable', 'string', 'max:20'],
            'harga_jual' => ['required', 'integer', 'min:0'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(self::KOLOM));
        $data['satuan'] = $input['satuan'] ?? 'pcs';
        $data['is_aktif'] = (bool) ($input['is_aktif'] ?? true);
        $id = self::id($input, 'id');

        if ($id === null) {
            $p = Produk::query()->create($data);

            return ActionResult::ok(data: ['id' => $p->id], subject: $p, before: [], after: $this->nilaiModel($p, self::KOLOM), message: "Produk {$p->nama} dibuat.");
        }

        $p = Produk::query()->findOrFail($id);

        if ($p->outlet_id !== (int) $data['outlet_id']) {
            return ActionResult::rejected('Produk tidak dapat dipindah ke outlet lain.');
        }

        [$before, $after] = $this->ubahModel($p, $data);

        return ActionResult::ok(data: ['id' => $p->id], subject: $p, before: $before, after: $after, message: "Produk {$p->nama} disimpan.");
    }
}
