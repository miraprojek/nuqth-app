<?php

namespace App\Accounting;

use App\Enums\StatusTagihan;
use App\Models\Pembayaran;
use App\Models\Tagihan;
use Illuminate\Support\Facades\DB;

/**
 * Subledger piutang (tagihan) dihitung ulang dari sumbernya: terbayar = Σ alokasi pembayaran diterima,
 * diskon = Σ potongan aktif. Dipanggil setiap kali pembayaran/potongan dibuat atau dibatalkan.
 */
final class Subledger
{
    public static function hitungUlang(int $tagihanId): Tagihan
    {
        $tagihan = Tagihan::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail($tagihanId);

        $terbayar = (int) DB::table('pembayaran_alokasi as a')
            ->join('pembayaran as p', 'p.id', '=', 'a.pembayaran_id')
            ->where('a.tagihan_id', $tagihanId)
            ->where('p.status', Pembayaran::DITERIMA)
            ->sum('a.jumlah');

        $diskon = (int) DB::table('tagihan_potongan')
            ->where('tagihan_id', $tagihanId)
            ->where('status', 'aktif')
            ->sum('jumlah');

        $tagihan->forceFill([
            'terbayar' => $terbayar,
            'diskon' => $diskon,
            'status' => $tagihan->status === StatusTagihan::Batal ? StatusTagihan::Batal : StatusTagihan::dari($tagihan->jumlah, $diskon, $terbayar),
        ])->save();

        return $tagihan;
    }
}
