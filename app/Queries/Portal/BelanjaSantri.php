<?php

namespace App\Queries\Portal;

use App\Models\BatasBelanja;
use App\Models\Santri;
use App\Support\Keuangan\SaldoSantri;
use App\Support\Koperasi\PinBelanja;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Kartu belanja koperasi di Portal: saldo, mutasi terbaru, batas, status PIN, dan riwayat belanja per barang (D-210). */
final class BelanjaSantri
{
    private const JENIS = ['topup' => 'Top-up saldo', 'belanja' => 'Belanja koperasi', 'batal' => 'Pembatalan'];

    /**
     * @return array{saldo: int, mutasi: Collection<int, array{tanggal: string, label: string, jumlah: int, saldo: int}>, batas_pondok: int, batas_wali: int|null, batas: int, terpakai: int, pin: string,
     *     belanja: Collection<int, array{nomor: string, tanggal: string, outlet: string, metode: string, total: int, batal: bool, item: list<string>}>}
     */
    public static function untuk(Santri $s): array
    {
        $b = BatasBelanja::query()->where('santri_id', $s->id)->first();
        $jual = DB::table('penjualan as p')->join('outlet as o', 'o.id', '=', 'p.outlet_id')->where('p.santri_id', $s->id)
            ->orderByDesc('p.id')->limit(10)->get(['p.id', 'p.nomor', 'p.created_at', 'p.metode', 'p.total', 'p.status', 'o.nama as outlet']);
        $item = DB::table('penjualan_item')->whereIn('penjualan_id', $jual->pluck('id'))->orderBy('id')->get(['penjualan_id', 'nama', 'qty'])->groupBy('penjualan_id');

        return [
            'saldo' => SaldoSantri::saldo($s->id),
            'mutasi' => DB::table('saldo_santri_mutasi')->where('santri_id', $s->id)->orderByDesc('id')->limit(6)->get(['tanggal', 'jenis', 'jumlah', 'saldo_setelah'])
                ->map(fn (\stdClass $m): array => ['tanggal' => (string) $m->tanggal, 'label' => self::JENIS[$m->jenis] ?? ucfirst((string) $m->jenis), 'jumlah' => (int) $m->jumlah, 'saldo' => (int) $m->saldo_setelah]),
            'batas_pondok' => SaldoSantri::batasPondok($b), 'batas_wali' => $b?->batas_wali, 'batas' => SaldoSantri::batasHarian($s->id),
            'terpakai' => SaldoSantri::belanjaHariIni($s->id, Carbon::today()->toDateString()), 'pin' => PinBelanja::status($b),
            'belanja' => $jual->map(fn (\stdClass $p): array => ['nomor' => (string) $p->nomor, 'tanggal' => (string) $p->created_at, 'outlet' => (string) $p->outlet, 'metode' => (string) $p->metode, 'total' => (int) $p->total,
                'batal' => $p->status === 'batal', 'item' => array_values($item->get($p->id, collect())->map(fn (\stdClass $i): string => $i->qty.' × '.$i->nama)->all())]),
        ];
    }
}
