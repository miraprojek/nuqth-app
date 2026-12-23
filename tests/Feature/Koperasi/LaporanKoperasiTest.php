<?php

use App\Actions\Koperasi\CatatPenjualan;
use App\Filament\Pages\Keuangan\LaporanKoperasi as Halaman;
use App\Models\AuditLog;
use App\Models\Outlet;
use App\Queries\Koperasi\LaporanKoperasi;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;

/** Tahap 12F-2 M2: laporan koperasi, Excel, dan PDF (D-215). */

/** @return array<string, mixed> tokoUji dengan dua penjualan tunai (roti ×2, roti ×1) dan satu yang dibatalkan */
function laporanKoperasiUji(): array
{
    $k = tokoUji();
    $jual = fn (int $qty) => jalankan(CatatPenjualan::class, $k['kasir'], ['outlet_id' => $k['toko'], 'metode' => 'tunai', 'item' => [['produk_id' => $k['roti'], 'qty' => $qty]]])->data['id'];
    $jual(2);
    $jual(1);
    batalkanUji('penjualan', $jual(4), $k['bendahara']);

    return $k;
}

/** @return array<string, array<string, mixed>> tabel laporan per judul */
function tabelLaporan(array $laporan): array
{
    return collect($laporan['tabel'])->keyBy('judul')->all();
}

it('menghitung penjualan, margin, dan persediaan, serta cocok dengan buku besar', function () {
    $k = laporanKoperasiUji();
    $t = tabelLaporan(LaporanKoperasi::untuk(now()->startOfMonth()->toDateString(), now()->toDateString(), $k['unit']->id));

    expect($t['Penjualan per outlet']['total'])->toBe(['Jumlah', 2, 15_000, 0, 0, 15_000, 9_000, 6_000])
        ->and($t['Barang dan layanan terlaris']['baris'][0])->toBe(['Roti cokelat', 3, 15_000, 9_000, 6_000])
        ->and($t['Hasil usaha dari buku besar']['total'])->toBe(['Hasil usaha', 6_000])
        ->and($t['Nilai persediaan']['total'][3])->toBe((int) DB::table('produk')->sum('nilai_stok'))
        ->and($t['Pencocokan buku besar dan kasir']['total'])->toBe(['Selisih', 0]);

    // Saringan outlet menyembunyikan bagian buku besar; unit lain kosong.
    expect(array_keys(tabelLaporan(LaporanKoperasi::untuk('2020-01-01', '2030-01-01', null, $k['toko']))))->toBe(['Penjualan per outlet', 'Barang dan layanan terlaris', 'Nilai persediaan'])
        ->and(tabelLaporan(LaporanKoperasi::untuk('2020-01-01', '2030-01-01', unit('SMP', 'smp')->id))['Penjualan per outlet'])->toMatchArray(['baris' => [], 'total' => null]);
});

it('diunduh sebagai PDF dan Excel, diaudit, dan menolak di luar cakupan', function () {
    $k = laporanKoperasiUji();
    $smp = unit('SMP', 'smp');
    $rentang = ['dari' => now()->startOfMonth()->toDateString(), 'sampai' => now()->toDateString()];
    masukSebagai($k['bendahara']);

    $pdf = $this->get(route('filament.admin.koperasi.laporan', ['format' => 'pdf', ...$rentang, 'unit_id' => $k['unit']->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
    expect(halamanPdf((string) $pdf))->toBeLessThanOrEqual(2);
    $this->get(route('filament.admin.koperasi.laporan', ['format' => 'pdf', ...$rentang]))->assertOk();

    $berkas = $this->get(route('filament.admin.koperasi.laporan', ['format' => 'xlsx', ...$rentang]))->assertOk()->baseResponse->getFile()->getPathname();
    $r = new Reader;
    $r->open($berkas);
    $sel = [];
    foreach ($r->getSheetIterator() as $lembar) {
        foreach ($lembar->getRowIterator() as $baris) {
            $sel[] = array_slice($baris->toArray(), 0, 2);
        }
    }
    $r->close();
    expect($sel)->toContain(['Hasil usaha', 6_000])->and(AuditLog::query()->where('action', 'koperasi.cetak_dokumen_koperasi')->count())->toBe(3);

    $this->get(route('filament.admin.koperasi.laporan', ['format' => 'pdf', 'dari' => '2020-01-01', 'sampai' => '2026-01-01']))->assertSessionHasErrors('sampai');

    // Kasir tidak punya izin laporan; pengguna satu unit tidak bisa membuka unit lain atau gabungan.
    masukSebagai($k['kasir']);
    $this->get(route('filament.admin.koperasi.laporan', ['format' => 'pdf', ...$rentang]))->assertForbidden();
    $this->get('/admin/keuangan/koperasi-laporan')->assertForbidden();
    $terbatas = pengguna('ustadz', [$k['unit']]);
    $terbatas->givePermissionTo('keuangan.laporan');
    masukSebagai($terbatas);
    $this->get(route('filament.admin.koperasi.laporan', ['format' => 'pdf', ...$rentang]))->assertForbidden();
    $this->get(route('filament.admin.koperasi.laporan', ['format' => 'pdf', ...$rentang, 'unit_id' => $smp->id]))->assertForbidden();
    $luar = Outlet::query()->create(['kode' => 'SMPK', 'nama' => 'Kantin SMP', 'tipe' => 'barang', 'unit_id' => $smp->id, 'akun_kas_id' => akunUji('1111')->id, 'is_aktif' => true]);
    $this->get(route('filament.admin.koperasi.laporan', ['format' => 'pdf', ...$rentang, 'unit_id' => $k['unit']->id, 'outlet_id' => $luar->id]))->assertForbidden();
    $this->get(route('filament.admin.koperasi.laporan', ['format' => 'pdf', ...$rentang, 'unit_id' => $k['unit']->id]))->assertOk();
    Livewire::test(Halaman::class, ['unitId' => $smp->id])->assertSet('unitId', $k['unit']->id)->assertDontSee('Semua unit');
});

it('tampil di layar dan mengikuti saringan', function () {
    $k = laporanKoperasiUji();
    masukSebagai($k['bendahara']);
    Livewire::test(Halaman::class)->assertOk()->assertSee('Hasil usaha')->assertSee('Rp15.000')
        ->set('outletId', $k['toko'])->assertDontSee('Hasil usaha dari buku besar')
        ->set('unitId', unit('SMP', 'smp')->id)->assertSet('outletId', null)->assertSee('Belum ada data')
        ->set('dari', 'bukan-tanggal')->assertOk();
});
