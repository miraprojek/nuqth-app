<?php

namespace App\Support\Koperasi;

use App\Enums\StatusDokumen;
use App\Models\KoperasiOpname;
use App\Models\KoperasiOpnameItem;
use App\Models\KoperasiPo;
use App\Models\KoperasiPoItem;
use App\Models\KoperasiShift;
use App\Models\RewardPegawai;
use App\Models\RewardPegawaiItem;
use App\Support\Ekspor\SelAman;
use App\Support\Keuangan\SaldoPegawai;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/** Ekspor Excel shift, pesanan, opname, reward, dan laporan per rentang tanggal; cakupan unit mengikuti pengguna dan semua sel lewat `SelAman`. */
final class EksporKoperasi
{
    /** Path berkas sementara. */
    public static function buat(string $jenis, string $dari, string $sampai): string
    {
        return self::tulis(self::baris($jenis, $dari, $sampai));
    }

    /** @param  array<string, mixed>  $l  hasil `LaporanKoperasi::untuk()`; angka tetap angka supaya bisa dijumlah di Excel */
    public static function laporan(array $l): string
    {
        $baris = [['Laporan Koperasi'], [$l['periode']], [$l['cakupan']], ...$l['angka']];

        foreach ($l['tabel'] as $t) {
            array_push($baris, [''], [$t['judul']], array_column($t['kolom'], 0), ...$t['baris'], ...($t['total'] === null ? [] : [$t['total']]), ...($t['catatan'] === null ? [] : [[$t['catatan']]]));
        }

        return self::tulis($baris);
    }

    /** @param  iterable<list<mixed>>  $baris */
    private static function tulis(iterable $baris): string
    {
        $path = storage_path('app/private/tmp/koperasi-'.uniqid('', true).'.xlsx');
        File::ensureDirectoryExists(dirname($path));
        $w = new Writer;
        $w->openToFile($path);

        foreach ($baris as $b) {
            $w->addRow(Row::fromValues(SelAman::baris($b)));
        }

        $w->close();

        return $path;
    }

    /** @return iterable<list<mixed>> */
    private static function baris(string $jenis, string $dari, string $sampai): iterable
    {
        if ($jenis === 'shift') {
            yield ['Nomor', 'Outlet', 'Kasir', 'Dibuka', 'Ditutup', 'Modal awal', 'Kas seharusnya', 'Uang laci', 'Selisih', 'Setoran', 'Status', 'Pemverifikasi', 'Catatan kasir', 'Catatan verifikasi'];

            foreach (KoperasiShift::query()->with(['outlet', 'kasir', 'pemverifikasi'])->whereDate('dibuka_at', '>=', $dari)->whereDate('dibuka_at', '<=', $sampai)->lazyById() as $s) {
                yield [$s->nomor, $s->outlet->nama, $s->kasir?->name, $s->dibuka_at->format('Y-m-d H:i'), $s->ditutup_at?->format('Y-m-d H:i'), $s->modal_awal, $s->kas_sistem, $s->kas_fisik, $s->selisih, $s->setoran,
                    $s->status->getLabel(), $s->pemverifikasi?->name, $s->catatan_kasir, $s->catatan_verifikasi];
            }

            return;
        }

        if ($jenis === 'reward') {
            yield ['Pegawai', 'NIY', 'Tahun', 'Reward kinerja', 'Reward insentif SHU', 'Jumlah reward', 'Saldo saat ini'];

            // Tanpa NIK dan rekening. Tahun mengikuti tanggal disetujui, sama dengan jurnalnya.
            $item = RewardPegawai::query()->where('status', StatusDokumen::Disetujui->value)->whereDate('diputus_at', '>=', $dari)->whereDate('diputus_at', '<=', $sampai)->with('item.pegawai.user')->get()
                ->flatMap(fn (RewardPegawai $r): array => $r->item->map(fn (RewardPegawaiItem $i): array => ['p' => $i->pegawai, 'tahun' => (int) $r->diputus_at?->year, 'sumber' => $r->sumber, 'jumlah' => $i->jumlah])->all());

            yield from $item->groupBy(fn (array $b): string => $b['p']->nama().'|'.$b['p']->id.'|'.$b['tahun'])->sortKeys()
                ->map(fn (Collection $g): array => [$g[0]['p']->nama(), $g[0]['p']->niy, $g[0]['tahun'], (int) $g->where('sumber', 'kinerja')->sum('jumlah'), (int) $g->where('sumber', 'shu')->sum('jumlah'), (int) $g->sum('jumlah'), SaldoPegawai::saldo($g[0]['p']->id)])->values()->all();

            return;
        }

        if ($jenis === 'po') {
            yield ['Nomor', 'Tanggal', 'Outlet', 'Vendor', 'Status', 'Kode', 'Barang', 'Dipesan', 'Diterima', 'Harga', 'Nilai pesanan', 'Nilai diterima'];

            foreach (KoperasiPo::query()->with(['outlet', 'vendor', 'item.produk'])->whereBetween('tanggal', [$dari, $sampai])->lazyById() as $p) {
                yield from $p->item->map(fn (KoperasiPoItem $i): array => [$p->nomor, $p->tanggal->toDateString(), $p->outlet->nama, $p->vendor->nama, $p->status->getLabel(), $i->produk->kode, $i->nama,
                    $i->qty_pesan, $i->qty_terima, $i->harga, $i->qty_pesan * $i->harga, $i->qty_terima * $i->harga])->values()->all();
            }

            return;
        }

        yield ['Nomor', 'Tanggal', 'Outlet', 'Status', 'Kode', 'Barang', 'Stok buku', 'Stok fisik', 'Selisih', 'Nilai selisih', 'Penghitung', 'Catatan'];

        foreach (KoperasiOpname::query()->with(['outlet', 'item.produk', 'item.penghitung'])->whereBetween('tanggal', [$dari, $sampai])->lazyById() as $o) {
            yield from $o->item->map(fn (KoperasiOpnameItem $i): array => [$o->nomor, $o->tanggal->toDateString(), $o->outlet->nama, $o->status->getLabel(), $i->produk->kode, $i->produk->nama,
                $i->stok_buku, $i->stok_fisik, $i->stok_fisik - $i->stok_buku, $i->nilai, $i->penghitung?->name, $i->catatan])->values()->all();
        }
    }
}
