<?php

namespace App\Actions\Koperasi;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Outlet;
use Illuminate\Validation\Rule;

/**
 * Tambah/ubah outlet koperasi atau laundry (⚙ koperasi, D-091). Barang = berstok; jasa = tanpa stok. R1.
 *
 * Input: id?, kode, nama, tipe (barang|jasa), unit_id?, akun_kas_id, is_aktif?
 */
final class SimpanOutlet extends Action
{
    use CakupanOutlet;
    use CakupanUnit;
    use MengubahModel;

    private const KOLOM = ['kode', 'nama', 'tipe', 'unit_id', 'akun_kas_id', 'is_aktif'];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan outlet koperasi';
    }

    public function permission(): string
    {
        return 'koperasi.kelola';
    }

    public function feature(): string
    {
        return 'koperasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input) && $this->bolehOutlet($actor, self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['nullable', 'integer', 'exists:outlet,id'],
            'kode' => ['required', 'string', 'max:20', 'alpha_dash', Rule::unique('outlet', 'kode')->ignore(self::id($input, 'id'))],
            'nama' => ['required', 'string', 'max:120'],
            'tipe' => ['required', Rule::in(['barang', 'jasa'])],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'akun_kas_id' => ['required', 'integer', Rule::exists('akun', 'id')->where('is_kas_bank', true)],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(self::KOLOM));
        $data['kode'] = strtoupper((string) $data['kode']);
        $data['is_aktif'] = (bool) ($input['is_aktif'] ?? true);
        $id = self::id($input, 'id');

        if ($id === null) {
            $o = Outlet::query()->create($data);

            return ActionResult::ok(data: ['id' => $o->id], subject: $o, before: [], after: $this->nilaiModel($o, self::KOLOM), message: "Outlet {$o->nama} dibuat.");
        }

        $o = Outlet::query()->findOrFail($id);

        if ($o->tipe !== $data['tipe'] && $o->produk()->where('stok', '>', 0)->exists()) {
            return ActionResult::rejected('Tipe outlet tidak dapat diubah selama masih ada stok barang.');
        }

        [$before, $after] = $this->ubahModel($o, $data);

        return ActionResult::ok(data: ['id' => $o->id], subject: $o, before: $before, after: $after, message: "Outlet {$o->nama} disimpan.");
    }
}
