<?php

namespace App\Accounting;

use App\Enums\StatusTagihan;
use App\Models\Pembayaran;
use App\Models\Tagihan;
use App\Models\TagihanJenis;
use App\Support\Integrasi\Webhook;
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

        $sebelum = $tagihan->status;

        $tagihan->forceFill([
            'terbayar' => $terbayar,
            'diskon' => $diskon,
            'status' => $tagihan->status === StatusTagihan::Batal ? StatusTagihan::Batal : StatusTagihan::dari($tagihan->jumlah, $diskon, $terbayar),
        ])->save();

        // Peralihan ke lunas → webhook `pembayaran.lunas` (dikirim setelah commit; batal bila transaksi/dry run dibatalkan).
        if ($sebelum !== StatusTagihan::Lunas && $tagihan->status === StatusTagihan::Lunas) {
            Webhook::pancarkan('pembayaran.lunas', [
                'tagihan_id' => $tagihan->id, 'santri_id' => $tagihan->santri_id, 'jenis' => TagihanJenis::query()->withoutGlobalScopes()->whereKey($tagihan->tagihan_jenis_id)->value('kode'), 'periode' => $tagihan->periode,
                'jumlah' => $tagihan->jumlah, 'unit_id' => $tagihan->unit_id,
            ]);
        }

        return $tagihan;
    }
}
