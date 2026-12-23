<?php

use App\Accounting\PetaAkun;
use App\Actions\Koperasi\AturBatasBelanja;
use App\Actions\Koperasi\BeliStok;
use App\Actions\Koperasi\CatatPenjualan;
use App\Actions\Koperasi\OpnameStok;
use App\Actions\Koperasi\SimpanProduk;
use App\Models\BatasBelanja;
use App\Models\Produk;
use App\Queries\Keuangan\SaldoAkun;
use App\Support\Keuangan\SaldoSantri;
use App\Support\Masker;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/** Tahap 12F-1 M1: nilai persediaan = buku besar, isolasi unit, dan batas belanja gabungan (D-205). */
beforeEach(fn () => hariUji('2026-12-10 08:00:00'));

function pastikanPersediaanCocok(): void
{
    expect((int) Produk::query()->withoutGlobalScopes()->sum('nilai_stok'))->toBe(SaldoAkun::bersih(PetaAkun::muat()->id(PetaAkun::PERSEDIAAN)))
        ->and(jurnalSemuaSeimbang())->toBeTrue();
}

it('menjaga nilai stok sama dengan akun persediaan walau harga tidak habis dibagi', function () {
    $k = tokoUji();
    $permen = jalankan(SimpanProduk::class, $k['bendahara'], ['outlet_id' => $k['toko'], 'kode' => 'PRM', 'nama' => 'Permen', 'harga_jual' => 500])->data['id'];
    $jual = fn (int $qty) => jalankan(CatatPenjualan::class, $k['kasir'], ['outlet_id' => $k['toko'], 'metode' => 'tunai', 'item' => [['produk_id' => $permen, 'qty' => $qty]]]);

    // 3 × 100 + 4 × 133 = 832 untuk 7 biji → HPP 118 sisa 6.
    jalankan(BeliStok::class, $k['bendahara'], ['produk_id' => $permen, 'qty' => 3, 'harga_satuan' => 100]);
    jalankan(BeliStok::class, $k['bendahara'], ['produk_id' => $permen, 'qty' => 4, 'harga_satuan' => 133]);
    $p = Produk::query()->findOrFail($permen);
    expect([$p->stok, $p->nilai_stok, $p->harga_pokok])->toBe([7, 832, 118]);
    pastikanPersediaanCocok();

    $pj = $jual(5);
    expect($p->refresh()->nilai_stok)->toBe(832 - 590);
    pastikanPersediaanCocok();

    batalkanUji('penjualan', $pj->data['id'], $k['bendahara']);
    expect([$p->refresh()->stok, $p->nilai_stok, $p->harga_pokok])->toBe([7, 832, 118]);
    pastikanPersediaanCocok();

    jalankan(OpnameStok::class, $k['bendahara'], ['produk_id' => $permen, 'stok_fisik' => 6]);
    pastikanPersediaanCocok();

    // Unit terakhir membawa sisa pembulatan: stok 0 berarti nilai 0.
    $jual(6);
    expect([$p->refresh()->stok, $p->nilai_stok])->toBe([0, 0]);
    pastikanPersediaanCocok();
});

it('mengembalikan stok barang berharga pokok nol saat penjualannya dibatalkan', function () {
    $k = tokoUji();
    $hibah = jalankan(SimpanProduk::class, $k['bendahara'], ['outlet_id' => $k['toko'], 'kode' => 'HBH', 'nama' => 'Buku hibah', 'harga_jual' => 1_000])->data['id'];
    jalankan(OpnameStok::class, $k['bendahara'], ['produk_id' => $hibah, 'stok_fisik' => 5]);
    $pj = jalankan(CatatPenjualan::class, $k['kasir'], ['outlet_id' => $k['toko'], 'metode' => 'tunai', 'item' => [['produk_id' => $hibah, 'qty' => 2]]]);
    batalkanUji('penjualan', $pj->data['id'], $k['bendahara']);

    expect(Produk::query()->findOrFail($hibah)->stok)->toBe(5);
    pastikanPersediaanCocok();
});

it('menolak pengelola unit lain mengubah produk, stok, atau menjual di outlet', function () {
    $k = tokoUji();
    $asing = pengguna('kasir_koperasi', [unit('SMP', 'smp')]);
    $asing->givePermissionTo('koperasi.kelola');

    expect(fn () => jalankan(SimpanProduk::class, $asing, ['id' => $k['roti'], 'outlet_id' => $k['toko'], 'kode' => 'RT01', 'nama' => 'X', 'harga_jual' => 1]))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(BeliStok::class, $asing, ['produk_id' => $k['roti'], 'qty' => 1, 'harga_satuan' => 1]))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(OpnameStok::class, $asing, ['produk_id' => $k['roti'], 'stok_fisik' => 0]))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(CatatPenjualan::class, $asing, ['outlet_id' => $k['toko'], 'metode' => 'tunai', 'item' => [['produk_id' => $k['roti'], 'qty' => 1]]]))->toThrow(AuthorizationException::class);

    test()->actingAs($asing);
    expect(Produk::query()->count())->toBe(0);
});

it('membatasi beli stok ke akun kas atau bank dan barcode unik per outlet', function () {
    $k = tokoUji();

    expect(fn () => jalankan(BeliStok::class, $k['bendahara'], ['produk_id' => $k['roti'], 'qty' => 1, 'harga_satuan' => 1_000, 'akun_kredit_id' => akunUji('2101')->id]))->toThrow(ValidationException::class)
        ->and(fn () => jalankan(SimpanProduk::class, $k['bendahara'], ['id' => $k['air'], 'outlet_id' => $k['toko'], 'kode' => 'AIR', 'barcode' => '8991234567890', 'nama' => 'Air', 'harga_jual' => 1]))->toThrow(ValidationException::class);
});

it('memakai angka terkecil antara batas pondok dan batas wali', function (?int $khusus, ?int $wali, int $hasil) {
    $santri = santriUji(unit());
    (new BatasBelanja)->forceFill(['santri_id' => $santri->id, 'batas_harian' => $khusus, 'batas_wali' => $wali])->save();

    expect(SaldoSantri::batasHarian($santri->id))->toBe($hasil);
})->with([
    'bawaan pondok' => [null, null, 50_000],
    'wali menurunkan' => [null, 20_000, 20_000],
    'wali tidak bisa menaikkan' => [30_000, 90_000, 30_000],
    'pondok tanpa batas, wali membatasi' => [0, 15_000, 15_000],
    'tanpa batas sama sekali' => [0, null, 0],
]);

it('tidak menghapus batas wali dan PIN saat batas pondok kembali ke bawaan', function () {
    $santri = santriUji(unit());
    (new BatasBelanja)->forceFill(['santri_id' => $santri->id, 'batas_harian' => 30_000, 'batas_wali' => 10_000, 'pin_hash' => 'x'])->save();
    jalankan(AturBatasBelanja::class, pengguna('bendahara'), ['santri_id' => $santri->id]);

    $b = BatasBelanja::query()->where('santri_id', $santri->id)->sole();
    expect([$b->batas_harian, $b->batas_wali, $b->pin_hash])->toBe([null, 10_000, 'x'])
        ->and($b->toArray())->not->toHaveKey('pin_hash');
});

it('menyembunyikan PIN belanja dari catatan audit', function () {
    expect(Masker::payload(['pin' => '123456', 'pin_belanja' => '123456', 'pin_baru' => '123456', 'pin_hash' => 'x']))
        ->each->toBe(Masker::HIDDEN);
});
