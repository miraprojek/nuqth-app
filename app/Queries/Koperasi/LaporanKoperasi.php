<?php

namespace App\Queries\Koperasi;

use App\Accounting\Rupiah;
use App\Models\Unit;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Laporan berjalan koperasi (D-215): satu susunan tabel untuk layar, PDF, dan Excel. Hasil usaha dari buku besar lewat `HasilUsaha`,
 * sisanya dari transaksi kasir yang tidak dibatalkan. Buku besar tidak mengenal outlet, jadi bagian itu hanya ada tanpa saringan outlet.
 */
final class LaporanKoperasi
{
    public const TERLARIS = 20;

    /**
     * @param  int|null  $unitId  null = semua unit
     * @return array{periode: string, cakupan: string, angka: list<array{0: string, 1: int}>, tabel: list<array{judul: string, kolom: list<array{0: string, 1: string}>, baris: list<list<string|int>>, total: list<string|int>|null, catatan: string|null}>}
     */
    public static function untuk(string $dari, string $sampai, ?int $unitId, ?int $outletId = null): array
    {
        $jual = fn (): Builder => self::saring(DB::table('penjualan as p')->join('outlet as o', 'o.id', '=', 'p.outlet_id'), $unitId, $outletId)
            ->where('p.status', 'selesai')->whereBetween('p.tanggal', [$dari, $sampai]);
        $outlet = $jual()->groupBy('o.id', 'o.nama')->orderBy('o.nama')
            ->selectRaw("o.nama, COUNT(*) AS n, SUM(p.total) AS omzet, SUM(p.total_hpp) AS hpp, SUM(CASE WHEN p.metode = 'tunai' THEN p.total ELSE 0 END) AS tunai,
                SUM(CASE WHEN p.metode = 'saldo' THEN p.total ELSE 0 END) AS saldo, SUM(CASE WHEN p.metode = 'saldo_pegawai' THEN p.total ELSE 0 END) AS pegawai")
            ->get()->map(fn (object $r): array => [(string) $r->nama, (int) $r->n, (int) $r->tunai, (int) $r->saldo, (int) $r->pegawai, (int) $r->omzet, (int) $r->hpp, (int) $r->omzet - (int) $r->hpp])->all();
        $barang = $jual()->join('penjualan_item as i', 'i.penjualan_id', '=', 'p.id')->groupBy('i.produk_id')->selectRaw('MAX(i.nama) AS nama, SUM(i.qty) AS qty, SUM(i.subtotal) AS omzet, SUM(i.hpp) AS hpp')
            ->orderByDesc('omzet')->orderBy('i.produk_id')->limit(self::TERLARIS)
            ->get()->map(fn (object $r): array => [(string) $r->nama, (int) $r->qty, (int) $r->omzet, (int) $r->hpp, (int) $r->omzet - (int) $r->hpp])->all();
        $stok = self::saring(DB::table('produk as pr')->join('outlet as o', 'o.id', '=', 'pr.outlet_id'), $unitId, $outletId)->where('o.tipe', 'barang')
            ->groupBy('o.id', 'o.nama')->orderBy('o.nama')->selectRaw('o.nama, SUM(CASE WHEN pr.stok > 0 THEN 1 ELSE 0 END) AS jenis, SUM(pr.stok) AS stok, SUM(pr.nilai_stok) AS nilai')
            ->get()->map(fn (object $r): array => [(string) $r->nama, (int) $r->jenis, (int) $r->stok, (int) $r->nilai])->all();

        $omzet = (int) array_sum(array_column($outlet, 5));
        $persediaan = (int) array_sum(array_column($stok, 3));
        $tabel = [];
        $angka = [['Penjualan kasir', $omzet], ['Margin penjualan', (int) array_sum(array_column($outlet, 7))]];

        if ($outletId === null) {
            $h = HasilUsaha::hitung($dari, $sampai, $unitId);
            $angka[] = ['Hasil usaha', $h['hasil']];
            $tabel[] = self::tabel('Hasil usaha dari buku besar', [['Uraian', 'teks'], ['Jumlah', 'uang']], [
                ['Pendapatan koperasi dan laundry', $h['pendapatan']], ['Harga pokok penjualan', -$h['hpp']], ['Selisih persediaan', -$h['selisih_persediaan']],
                ['Selisih kas shift', -$h['selisih_kas']], ['Beban operasional', -$h['beban_operasional']],
            ], ['Hasil usaha', $h['hasil']]);
        }

        $tabel[] = self::tabel('Penjualan per outlet', [['Outlet', 'teks'], ['Transaksi', 'angka'], ['Tunai', 'uang'], ['Saldo '.istilah('santri'), 'uang'], ['Saldo pegawai', 'uang'], ['Penjualan', 'uang'], ['Harga pokok', 'uang'], ['Margin', 'uang']],
            $outlet, self::jumlah($outlet));
        $tabel[] = self::tabel('Barang dan layanan terlaris', [['Nama', 'teks'], ['Terjual', 'angka'], ['Penjualan', 'uang'], ['Harga pokok', 'uang'], ['Margin', 'uang']], $barang, null,
            count($barang) === self::TERLARIS ? self::TERLARIS.' nama dengan penjualan terbesar.' : null);
        $tabel[] = self::tabel('Nilai persediaan', [['Outlet', 'teks'], ['Jenis barang', 'angka'], ['Stok', 'angka'], ['Nilai', 'uang']], $stok, self::jumlah($stok), 'Posisi saat laporan dibuka, bukan pada tanggal akhir periode.');

        if ($outletId === null) {
            $tabel[] = self::tabel('Pencocokan buku besar dan kasir', [['Uraian', 'teks'], ['Jumlah', 'uang']], [['Pendapatan di buku besar', $h['pendapatan']], ['Penjualan di kasir', $omzet]],
                ['Selisih', $h['pendapatan'] - $omzet], 'Selisih bisa muncul bila penjualan dibatalkan pada periode lain atau pendapatan koperasi dijurnal manual.');
        }

        $unit = $unitId === null ? 'Semua unit' : (string) Unit::query()->withoutGlobalScopes()->whereKey($unitId)->value('nama');
        $namaOutlet = $outletId === null ? 'semua outlet' : (string) DB::table('outlet')->where('id', $outletId)->value('nama');

        return ['periode' => Carbon::parse($dari)->translatedFormat('j F Y').' – '.Carbon::parse($sampai)->translatedFormat('j F Y'), 'cakupan' => "{$unit} · {$namaOutlet}",
            'angka' => [...$angka, ['Nilai persediaan', $persediaan]], 'tabel' => $tabel];
    }

    /** Teks sel untuk layar dan PDF; Excel memakai angka aslinya. */
    public static function sel(string|int $nilai, string $jenis): string
    {
        return match (true) {
            is_string($nilai) => $nilai,
            $jenis === 'uang' => Rupiah::format($nilai),
            default => number_format($nilai, 0, ',', '.'),
        };
    }

    private static function saring(Builder $q, ?int $unitId, ?int $outletId): Builder
    {
        return $q->when($unitId !== null, fn (Builder $w) => $w->where('o.unit_id', $unitId))->when($outletId !== null, fn (Builder $w) => $w->where('o.id', $outletId));
    }

    /**
     * @param  list<array{0: string, 1: string}>  $kolom
     * @param  array<int, list<string|int>>  $baris
     * @param  list<string|int>|null  $total
     * @return array{judul: string, kolom: list<array{0: string, 1: string}>, baris: list<list<string|int>>, total: list<string|int>|null, catatan: string|null}
     */
    private static function tabel(string $judul, array $kolom, array $baris, ?array $total, ?string $catatan = null): array
    {
        return ['judul' => $judul, 'kolom' => $kolom, 'baris' => array_values($baris), 'total' => $baris === [] ? null : $total, 'catatan' => $catatan];
    }

    /**
     * @param  array<int, list<string|int>>  $baris
     * @return list<string|int>
     */
    private static function jumlah(array $baris): array
    {
        return $baris === [] ? [] : ['Jumlah', ...array_map(fn (int $k): int => (int) array_sum(array_column($baris, $k)), range(1, count($baris[0]) - 1))];
    }
}
