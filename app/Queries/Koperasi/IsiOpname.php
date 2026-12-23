<?php

namespace App\Queries\Koperasi;

use App\Models\KoperasiOpname;
use App\Models\KoperasiOpnameItem;
use App\Models\Produk;
use App\Models\User;

/** Isi berita acara stock opname yang dibekukan saat disahkan (D-208). */
final class IsiOpname
{
    /** @return array<string, mixed> */
    public static function beku(KoperasiOpname $o, ?string $jurnal): array
    {
        $o->load(['outlet.unit', 'pengaju', 'pengesah', 'item.produk']);
        $item = $o->item->sortBy('produk.nama')->values();

        return [
            'nomor' => $o->nomor, 'tanggal' => $o->tanggal->toDateString(), 'outlet' => $o->outlet->nama, 'unit' => $o->outlet->unit->nama ?? null, 'catatan' => $o->catatan,
            'item' => $item->map(fn (KoperasiOpnameItem $i): array => ['kode' => $i->produk->kode, 'nama' => $i->produk->nama, 'satuan' => $i->produk->satuan, 'buku' => $i->stok_buku, 'fisik' => $i->stok_fisik,
                'selisih' => $i->stok_fisik - $i->stok_buku, 'nilai' => (int) $i->nilai, 'catatan' => $i->catatan])->all(),
            'dihitung' => $item->count(), 'cocok' => $item->filter(fn (KoperasiOpnameItem $i): bool => $i->stok_fisik === $i->stok_buku)->count(), 'belum_dihitung' => self::belum($o),
            'nilai_kurang' => (int) $item->sum(fn (KoperasiOpnameItem $i): int => min(0, (int) $i->nilai)), 'nilai_lebih' => (int) $item->sum(fn (KoperasiOpnameItem $i): int => max(0, (int) $i->nilai)),
            'nilai_selisih' => (int) $o->nilai_selisih, 'jurnal' => $jurnal,
            'penghitung' => User::query()->whereKey($item->pluck('dihitung_oleh')->unique()->filter()->all())->orderBy('name')->pluck('name')->all(),
            'pengaju' => $o->pengaju->name ?? null, 'pengesah' => $o->pengesah->name ?? null, 'disahkan_at' => $o->disahkan_at?->format('Y-m-d H:i:s'),
        ];
    }

    /** Produk aktif outlet yang belum dihitung di sesi ini. */
    public static function belum(KoperasiOpname $o): int
    {
        return Produk::query()->withoutGlobalScopes(['unit'])->where('outlet_id', $o->outlet_id)->where('is_aktif', true)->whereNotIn('id', $o->item()->select('produk_id'))->count();
    }
}
