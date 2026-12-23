<?php

namespace App\Queries\Koperasi;

use App\Models\KoperasiPo;
use App\Models\KoperasiPoItem;

/** Isi PO yang dibekukan saat dipesan (D-207): perubahan nama barang atau vendor kemudian tidak mengubah dokumen. */
final class IsiPesanan
{
    /** @return array<string, mixed> */
    public static function beku(KoperasiPo $po): array
    {
        $po->loadMissing(['outlet.unit', 'vendor', 'pengaju', 'penyetuju', 'item.produk']);

        return [
            'nomor' => $po->nomor, 'tanggal' => $po->tanggal->toDateString(), 'perkiraan_datang' => $po->perkiraan_datang?->toDateString(),
            'outlet' => $po->outlet->nama, 'unit' => $po->outlet->unit->nama ?? null,
            'vendor' => ['nama' => $po->vendor->nama, 'kontak' => $po->vendor->kontak, 'telepon' => $po->vendor->telepon, 'alamat' => $po->vendor->alamat],
            'item' => $po->item->map(fn (KoperasiPoItem $i): array => ['kode' => $i->produk->kode, 'nama' => $i->nama, 'satuan' => $i->produk->satuan, 'qty' => $i->qty_pesan, 'harga' => $i->harga, 'subtotal' => $i->qty_pesan * $i->harga])->all(),
            'total' => $po->total, 'catatan' => $po->catatan, 'pengaju' => $po->pengaju->name ?? null, 'penyetuju' => $po->penyetuju->name ?? null,
        ];
    }
}
