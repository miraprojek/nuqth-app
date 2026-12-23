<?php

namespace App\Queries\Koperasi;

use App\Accounting\Rupiah;
use App\Models\KoperasiShift;
use App\Models\Penjualan;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Angka satu shift kasir (D-206): penjualan per metode, pengembalian tunai, dan kas yang seharusnya ada di laci. */
final class RingkasanShift
{
    /**
     * Penjualan yang kemudian dibatalkan tetap dihitung masuk; uang keluarnya dicatat di shift yang mengembalikan.
     *
     * @return array{tunai: int, tunai_n: int, saldo: int, saldo_n: int, saldo_pegawai: int, saldo_pegawai_n: int, kembali: int, kas_sistem: int}
     */
    public static function hitung(KoperasiShift $s): array
    {
        $masuk = Penjualan::query()->withoutGlobalScopes()->where('shift_id', $s->id)
            ->selectRaw('metode, COUNT(*) AS n, COALESCE(SUM(total), 0) AS jumlah')->groupBy('metode')->toBase()->get()->keyBy('metode');
        $kembali = (int) self::pengembalian($s)->sum('total');
        $tunai = (int) ($masuk->get('tunai')->jumlah ?? 0);

        return [
            'tunai' => $tunai, 'tunai_n' => (int) ($masuk->get('tunai')->n ?? 0),
            'saldo' => (int) ($masuk->get('saldo')->jumlah ?? 0), 'saldo_n' => (int) ($masuk->get('saldo')->n ?? 0),
            'saldo_pegawai' => (int) ($masuk->get('saldo_pegawai')->jumlah ?? 0), 'saldo_pegawai_n' => (int) ($masuk->get('saldo_pegawai')->n ?? 0),
            'kembali' => $kembali, 'kas_sistem' => $s->modal_awal + $tunai - $kembali,
        ];
    }

    /**
     * Isi laporan yang dibekukan saat verifikasi. Nama disalin supaya laporan lama tidak ikut berubah.
     *
     * @return array<string, mixed>
     */
    public static function beku(KoperasiShift $s): array
    {
        $s->loadMissing(['outlet.unit', 'kasir', 'pemverifikasi', 'akunSetoran']);

        return [
            'nomor' => $s->nomor, 'outlet' => $s->outlet->nama, 'unit' => $s->outlet->unit->nama ?? null, 'kasir' => $s->kasir->name ?? '—',
            'dibuka_at' => $s->dibuka_at->format('Y-m-d H:i:s'), 'ditutup_at' => $s->ditutup_at?->format('Y-m-d H:i:s'),
            'modal_awal' => $s->modal_awal, ...self::hitung($s), 'kas_sistem' => (int) $s->kas_sistem, 'kas_fisik' => (int) $s->kas_fisik, 'selisih' => (int) $s->selisih,
            'setoran' => (int) $s->setoran, 'akun_setoran' => $s->akunSetoran === null ? null : $s->akunSetoran->kode.' '.$s->akunSetoran->nama,
            'pecahan' => $s->pecahan ?? [], 'catatan_kasir' => $s->catatan_kasir, 'catatan_verifikasi' => $s->catatan_verifikasi,
            'pemverifikasi' => $s->pemverifikasi->name ?? null, 'diverifikasi_at' => $s->diverifikasi_at?->format('Y-m-d H:i:s'),
            'ditutup_oleh' => $s->data['ditutup_oleh'] ?? $s->kasir_id,
            'pengembalian' => self::pengembalian($s)->map(fn (object $p): array => ['nomor' => (string) $p->nomor, 'total' => (int) $p->total])->values()->all(),
            'barang' => DB::table('penjualan_item as i')->join('penjualan as p', 'p.id', '=', 'i.penjualan_id')->where('p.shift_id', $s->id)->where('p.status', 'selesai')
                ->groupBy('i.produk_id')->selectRaw('MAX(i.nama) AS nama, SUM(i.qty) AS qty, SUM(i.subtotal) AS subtotal')->orderByDesc('subtotal')->orderBy('i.produk_id')->get()
                ->map(fn (object $b): array => ['nama' => (string) $b->nama, 'qty' => (int) $b->qty, 'subtotal' => (int) $b->subtotal])->all(),
        ];
    }

    public static function teksSelisih(int $selisih): string
    {
        return match (true) {
            $selisih < 0 => 'Kurang '.Rupiah::format(-$selisih),
            $selisih > 0 => 'Lebih '.Rupiah::format($selisih),
            default => 'Pas',
        };
    }

    /** @return Collection<int, \stdClass> */
    private static function pengembalian(KoperasiShift $s): Collection
    {
        return DB::table('penjualan')->where('batal_shift_id', $s->id)->orderBy('id')->get(['nomor', 'total']);
    }
}
