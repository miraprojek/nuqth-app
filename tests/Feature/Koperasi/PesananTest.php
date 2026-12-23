<?php

use App\Actions\Keuangan\BayarUtang;
use App\Actions\Koperasi\AjukanPo;
use App\Actions\Koperasi\BatalkanPo;
use App\Actions\Koperasi\BeliStok;
use App\Actions\Koperasi\BukaShift;
use App\Actions\Koperasi\CatatPenjualan;
use App\Actions\Koperasi\SetujuiPo;
use App\Actions\Koperasi\SimpanPo;
use App\Actions\Koperasi\TerimaBarang;
use App\Enums\StatusDokumen;
use App\Enums\StatusKoperasi;
use App\Filament\Resources\PesananBarang\Pages\ManagePesananBarang;
use App\Models\Jurnal;
use App\Models\KoperasiPo;
use App\Models\KoperasiTerima;
use App\Models\Produk;
use App\Models\Utang;
use App\Models\Vendor;
use App\Queries\Keuangan\SaldoAkun;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Tahap 12F-1 M4: pesanan barang, persetujuan, penerimaan bertahap, utang, dan pembatalan (D-207). */
beforeEach(fn () => hariUji('2026-12-10 08:00:00'));

/** @return array<string, mixed> tokoUji + vendor + PO 10 roti @3.100 & 5 air @2.100 (total 41.500) */
function poUji(int $harga = 3_100, bool $ajukan = true): array
{
    $k = tokoUji();
    $k['vendor'] = Vendor::query()->create(['kode' => 'V-UJI', 'nama' => 'Grosir Amanah', 'is_aktif' => true])->id;
    $k['po'] = jalankan(SimpanPo::class, $k['kasir'], ['outlet_id' => $k['toko'], 'vendor_id' => $k['vendor'],
        'item' => [['produk_id' => $k['roti'], 'qty' => 10, 'harga' => $harga], ['produk_id' => $k['air'], 'qty' => 5, 'harga' => 2_100]]])->data['id'];

    if ($ajukan) {
        jalankan(AjukanPo::class, $k['kasir'], ['id' => $k['po']]);
    }

    [$k['brRoti'], $k['brAir']] = KoperasiPo::query()->findOrFail($k['po'])->item->pluck('id')->all();

    return $k;
}

function terima(array $k, int $roti, int $air, array $tambahan = [])
{
    return jalankan(TerimaBarang::class, $k['bendahara'], [...['po_id' => $k['po'], 'cara_bayar' => 'kas', 'item' => [['id' => $k['brRoti'], 'qty' => $roti], ['id' => $k['brAir'], 'qty' => $air]]], ...$tambahan]);
}

function persediaanCocok(): bool
{
    return (int) Produk::query()->withoutGlobalScopes()->sum('nilai_stok') === SaldoAkun::bersih(akunUji('1301')->id);
}

it('menerima bertahap, satu jurnal per penerimaan, dan menolak kelebihan', function () {
    $k = poUji();
    $awal = Jurnal::query()->count();
    expect(KoperasiPo::query()->sole())->status->toBe(StatusKoperasi::Dipesan)->total->toBe(41_500);

    $a = terima($k, 4, 0, ['kunci' => 'T-1']);
    expect(terima($k, 4, 0, ['kunci' => 'T-1'])->data['id'])->toBe($a->data['id'])
        ->and($a->data)->toMatchArray(['total' => 12_400, 'status_po' => 'sebagian'])
        ->and(fn () => terima($k, 7, 0))->toThrow(ValidationException::class)
        ->and(fn () => terima($k, 0, 0))->toThrow(ValidationException::class)
        ->and(terima($k, 6, 5)->data['status_po'])->toBe('diterima')
        ->and(terima($k, 1, 0)->isOk())->toBeFalse()
        ->and(Jurnal::query()->count() - $awal)->toBe(2)
        ->and(Produk::query()->findOrFail($k['roti'])->stok)->toBe(30)
        ->and(persediaanCocok())->toBeTrue();
});

it('mewajibkan penyetuju lain untuk pesanan bernilai besar', function () {
    $k = poUji(600_000);
    expect(KoperasiPo::query()->sole()->status)->toBe(StatusKoperasi::Menunggu)
        ->and(terima($k, 1, 0)->isOk())->toBeFalse()
        ->and(fn () => jalankan(SetujuiPo::class, $k['kasir'], ['id' => $k['po'], 'setujui' => true]))->toThrow(AuthorizationException::class);

    // Bendahara yang membuat sendiri tidak boleh menyetujui.
    $sendiri = jalankan(SimpanPo::class, $k['bendahara'], ['outlet_id' => $k['toko'], 'vendor_id' => $k['vendor'], 'item' => [['produk_id' => $k['roti'], 'qty' => 10, 'harga' => 900_000]]])->data['id'];
    jalankan(AjukanPo::class, $k['bendahara'], ['id' => $sendiri]);
    expect(jalankan(SetujuiPo::class, $k['bendahara'], ['id' => $sendiri, 'setujui' => true])->isOk())->toBeFalse();

    jalankan(SetujuiPo::class, $k['bendahara'], ['id' => $k['po'], 'setujui' => false, 'alasan' => 'Harga terlalu tinggi']);
    expect(KoperasiPo::query()->findOrFail($k['po'])->status)->toBe(StatusKoperasi::Draf);
    jalankan(AjukanPo::class, $k['kasir'], ['id' => $k['po']]);
    expect(jalankan(SetujuiPo::class, $k['bendahara'], ['id' => $k['po'], 'setujui' => true])->isOk())->toBeTrue()
        ->and(KoperasiPo::query()->findOrFail($k['po'])->data)->toMatchArray(['total' => 6_010_500, 'penyetuju' => $k['bendahara']->name]);
});

it('mencatat utang yang dilunasi lewat BayarUtang dan mengikat pembatalannya', function () {
    $k = poUji();
    $t = terima($k, 10, 5, ['cara_bayar' => 'utang', 'jatuh_tempo' => '2027-01-10', 'no_faktur' => 'F-77']);
    $utang = Utang::query()->findOrFail($t->data['utang_id']);
    expect($utang)->jumlah->toBe(41_500)->status->toBe(StatusDokumen::Belum)
        ->and($utang->jurnal_id)->toBe(KoperasiTerima::query()->sole()->jurnal_id)
        ->and(-SaldoAkun::bersih(akunUji('2101')->id))->toBe(41_500)
        // Utang asal penerimaan tidak boleh dibatalkan sendiri.
        ->and(fn () => batalkanUji('utang', $utang->id, $k['bendahara']))->toThrow(ValidationException::class);

    jalankan(BayarUtang::class, $k['bendahara'], ['utang_id' => $utang->id, 'jumlah' => 1_500, 'akun_kas_id' => akunUji('1112')->id]);
    expect(fn () => batalkanUji('koperasi_terima', $t->data['id'], $k['bendahara']))->toThrow(ValidationException::class);
});

it('membatalkan penerimaan: stok, nilai, utang, dan sisa pesanan kembali; ditolak bila barang sudah terjual', function () {
    $k = poUji();
    $t = terima($k, 10, 5, ['cara_bayar' => 'utang', 'jatuh_tempo' => '2027-01-10'])->data;
    batalkanUji('koperasi_terima', $t['id'], $k['bendahara']);

    expect(Produk::query()->findOrFail($k['roti']))->stok->toBe(20)->nilai_stok->toBe(60_000)
        ->and(Utang::query()->sole()->status)->toBe(StatusDokumen::Batal)
        ->and(KoperasiTerima::query()->sole()->status)->toBe(StatusKoperasi::Batal)
        ->and(KoperasiPo::query()->sole())->status->toBe(StatusKoperasi::Dipesan)
        ->and(KoperasiPo::query()->sole()->item->sum('qty_terima'))->toBe(0)
        ->and(persediaanCocok())->toBeTrue()->and(jurnalSemuaSeimbang())->toBeTrue();

    $lagi = terima($k, 10, 5)->data;
    jalankan(CatatPenjualan::class, $k['kasir'], ['outlet_id' => $k['toko'], 'metode' => 'tunai', 'item' => [['produk_id' => $k['roti'], 'qty' => 25]]]);
    expect(fn () => batalkanUji('koperasi_terima', $lagi['id'], $k['bendahara']))->toThrow(ValidationException::class)
        ->and(persediaanCocok())->toBeTrue();
});

it('menolak belanja stok dari kas outlet selama shift terbuka', function () {
    $k = poUji();
    jalankan(BukaShift::class, $k['kasir'], ['outlet_id' => $k['toko'], 'modal_awal' => 0]);

    expect(fn () => terima($k, 1, 0))->toThrow(ValidationException::class)
        ->and(fn () => jalankan(BeliStok::class, $k['bendahara'], ['produk_id' => $k['roti'], 'qty' => 1, 'harga_satuan' => 3_000]))->toThrow(ValidationException::class)
        ->and(terima($k, 1, 0, ['akun_kas_id' => akunUji('1112')->id])->isOk())->toBeTrue();
});

it('membatalkan pesanan atau menutup sisanya, dan menjaga cakupan unit', function () {
    $k = poUji();
    $asing = pengguna('kasir_koperasi', [unit('SMP', 'smp')]);
    expect(fn () => jalankan(BatalkanPo::class, $asing, ['id' => $k['po'], 'alasan' => 'Tidak jadi']))->toThrow(AuthorizationException::class);

    terima($k, 1, 0);
    jalankan(BatalkanPo::class, $k['kasir'], ['id' => $k['po'], 'alasan' => 'Vendor kehabisan barang']);
    expect(KoperasiPo::query()->sole()->status)->toBe(StatusKoperasi::Ditutup)->and(terima($k, 1, 0)->isOk())->toBeFalse();
});

it('membuat, mengajukan, dan menerima pesanan dari layar', function () {
    $k = poUji(ajukan: false);
    masukSebagai($k['bendahara']);
    $po = KoperasiPo::query()->sole();

    Livewire::test(ManagePesananBarang::class)->assertCanSeeTableRecords([$po])
        ->callAction(TestAction::make('buat')->table(), ['outlet_id' => $k['toko'], 'vendor_id' => $k['vendor'], 'item' => [['produk_id' => $k['roti'], 'qty' => 2, 'harga' => 3_000]]])->assertHasNoFormErrors()
        ->callAction(TestAction::make('ajukan')->table($po))
        ->mountAction(TestAction::make('rincian')->table($po))->assertMountedActionModalSee('Grosir Amanah')->unmountAction()
        ->callAction(TestAction::make('terima')->table($po))->assertHasNoFormErrors();

    expect($po->refresh()->status)->toBe(StatusKoperasi::Diterima)->and(KoperasiPo::query()->count())->toBe(2);

    masukSebagai(pengguna('kasir_koperasi', [unit('SMP', 'smp')]));
    Livewire::test(ManagePesananBarang::class)->assertCanNotSeeTableRecords([$po]);
});
