<?php

namespace App\Actions\Koperasi;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKoperasi;
use App\Models\KoperasiPo;
use App\Models\Outlet;
use App\Models\Produk;
use App\Support\Keuangan\Penomoran;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Buat atau ubah draf pesanan barang ke vendor (D-207). PO tidak menjurnal. R1.
 *
 * Input: id?, outlet_id, vendor_id, tanggal?, perkiraan_datang?, catatan?, item [{produk_id, qty, harga}]
 */
final class SimpanPo extends Action
{
    use CakupanOutlet;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan pesanan barang';
    }

    public function permission(): string
    {
        return 'koperasi.po';
    }

    public function feature(): string
    {
        return 'koperasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehOutlet($actor, self::id($input, 'outlet_id')) && $this->bolehOutletDari($actor, 'koperasi_po', self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['nullable', 'integer', 'exists:koperasi_po,id'],
            'outlet_id' => ['required', 'integer', Rule::exists('outlet', 'id')->where('is_aktif', true)->where('tipe', 'barang')],
            'vendor_id' => ['required', 'integer', Rule::exists('vendor', 'id')->where('is_aktif', true)],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'perkiraan_datang' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:tanggal'],
            'catatan' => ['nullable', 'string', 'max:255'],
            'item' => ['required', 'array', 'min:1', 'max:100'],
            'item.*.produk_id' => ['required', 'integer', 'distinct', Rule::exists('produk', 'id')->where('outlet_id', $input['outlet_id'] ?? 0)->where('is_aktif', true)],
            'item.*.qty' => ['required', 'integer', 'min:1', 'max:100000'],
            'item.*.harga' => ['required', 'integer', 'min:1', 'max:1000000000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $id = self::id($input, 'id');
        $po = $id === null ? new KoperasiPo : KoperasiPo::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail($id);
        $outlet = Outlet::query()->withoutGlobalScopes()->findOrFail((int) $input['outlet_id']);

        if ($po->exists && $po->status !== StatusKoperasi::Draf) {
            return ActionResult::rejected("Pesanan {$po->nomor} sudah diajukan dan tidak bisa diubah.");
        }

        if ($po->exists && $po->outlet_id !== $outlet->id) {
            throw ValidationException::withMessages(['outlet_id' => 'Outlet pesanan tidak bisa diganti. Buat pesanan baru.']);
        }

        $nama = Produk::query()->withoutGlobalScopes()->whereKey(array_column($input['item'], 'produk_id'))->pluck('nama', 'id');
        $item = array_map(fn (array $i): array => ['produk_id' => (int) $i['produk_id'], 'nama' => (string) $nama[(int) $i['produk_id']], 'qty_pesan' => (int) $i['qty'], 'harga' => (int) $i['harga']], array_values($input['item']));
        $total = array_sum(array_map(fn (array $i): int => $i['qty_pesan'] * $i['harga'], $item));
        $sebelum = $po->exists ? ['total' => $po->total, 'item' => $po->item()->count()] : [];
        $tanggal = (string) ($input['tanggal'] ?? ($po->exists ? $po->tanggal->toDateString() : Carbon::today()->toDateString()));

        $po->fill(['vendor_id' => (int) $input['vendor_id'], 'tanggal' => $tanggal, 'perkiraan_datang' => $input['perkiraan_datang'] ?? null, 'catatan' => $input['catatan'] ?? null, 'total' => $total]);

        if (! $po->exists) {
            $po->fill(['nomor' => Penomoran::berikut('koperasi_po', 'PO-'.Carbon::parse($tanggal)->format('Ym').'-'), 'unit_id' => $outlet->unit_id, 'outlet_id' => $outlet->id, 'status' => StatusKoperasi::Draf]);
        }

        $po->save();
        $po->item()->delete(); // baris draf; belum pernah menjadi transaksi
        $po->item()->createMany($item);

        return ActionResult::ok(data: ['id' => $po->id, 'nomor' => $po->nomor, 'total' => $total], subject: $po, before: $sebelum, after: ['nomor' => $po->nomor, 'total' => $total, 'item' => count($item)], message: "Pesanan {$po->nomor} disimpan sebagai draf.");
    }
}
