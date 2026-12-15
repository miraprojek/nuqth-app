<?php

use App\Actions\Absensi\DaftarkanKartuRfid;
use App\Actions\Keuangan\AjukanPembatalan;
use App\Actions\Keuangan\PutuskanPersetujuan;
use App\Actions\Koperasi\AjukanTopup;
use App\Actions\Koperasi\AturBatasBelanja;
use App\Actions\Koperasi\BeliStok;
use App\Actions\Koperasi\CatatPenjualan;
use App\Actions\Koperasi\OpnameStok;
use App\Actions\Koperasi\SimpanOutlet;
use App\Actions\Koperasi\SimpanProduk;
use App\Actions\Koperasi\VerifikasiTopup;
use App\Agent\Actor;
use App\Filament\Pages\Keuangan\KasirKoperasi;
use App\Models\KartuRfid;
use App\Models\Produk;
use App\Models\Wali;
use App\Queries\Keuangan\SaldoAkun;
use App\Support\FeatureFlags;
use App\Support\Keuangan\KartuSantri;
use App\Support\Keuangan\SaldoSantri;
use App\Support\Settings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Fase 7: koperasi & laundry multi-outlet, kasir POS dengan kartu, saldo santri, batas belanja harian (D-091).
 */
function siapkanKoperasi(): array
{
    $unit = unit('TMI', 'tmi');
    $bendahara = pengguna('bendahara');
    $kasir = pengguna('kasir_koperasi', [$unit]);
    $santri = santriUji($unit);
    jalankan(DaftarkanKartuRfid::class, Actor::system(), ['uid' => 'a1:b2:c3:d4', 'pemilik_type' => 'santri', 'pemilik_id' => $santri->id]);

    $toko = jalankan(SimpanOutlet::class, $bendahara, ['kode' => 'KOP', 'nama' => 'Koperasi Putra', 'tipe' => 'barang', 'unit_id' => $unit->id, 'akun_kas_id' => akunUji('1111')->id])->data['id'];
    $laundry = jalankan(SimpanOutlet::class, $bendahara, ['kode' => 'LDR', 'nama' => 'Laundry', 'tipe' => 'jasa', 'unit_id' => $unit->id, 'akun_kas_id' => akunUji('1111')->id])->data['id'];
    $roti = jalankan(SimpanProduk::class, $bendahara, ['outlet_id' => $toko, 'kode' => 'RT01', 'nama' => 'Roti cokelat', 'harga_jual' => 5_000])->data['id'];
    $cuci = jalankan(SimpanProduk::class, $bendahara, ['outlet_id' => $laundry, 'kode' => 'CK', 'nama' => 'Cuci kiloan', 'satuan' => 'kg', 'harga_jual' => 7_000])->data['id'];

    return compact('unit', 'bendahara', 'kasir', 'santri', 'toko', 'laundry', 'roti', 'cuci');
}

it('top-up wali diverifikasi, belanja via kartu RFID memotong saldo & stok dengan HPP, dan batas harian ditegakkan', function () {
    hariUji('2026-11-10 08:00:00');
    coaUji();
    $k = siapkanKoperasi();

    // Wali hanya bisa top-up untuk santrinya sendiri.
    $userWali = pengguna('wali_santri');
    $wali = Wali::query()->create(['nama' => 'Bapak Uji', 'hubungan' => 'ayah', 'user_id' => $userWali->id]);
    $k['santri']->wali()->attach($wali->id, ['hubungan' => 'ayah', 'is_utama' => true]);
    $lain = santriUji($k['unit']);
    expect(fn () => jalankan(AjukanTopup::class, $userWali, ['santri_id' => $lain->id, 'jumlah' => 50_000, 'metode' => 'transfer']))->toThrow(AuthorizationException::class);

    $t = jalankan(AjukanTopup::class, $userWali, ['santri_id' => $k['santri']->id, 'jumlah' => 100_000, 'metode' => 'transfer', 'tanggal_transfer' => '2026-11-10']);
    expect(SaldoSantri::saldo($k['santri']->id))->toBe(0);
    jalankan(VerifikasiTopup::class, $k['bendahara'], ['id' => $t->data['id'], 'setujui' => true, 'akun_kas_id' => akunUji('1112')->id]);
    expect(SaldoSantri::saldo($k['santri']->id))->toBe(100_000)->and(SaldoAkun::saldo(akunUji('2107')))->toBe(100_000);

    jalankan(BeliStok::class, $k['bendahara'], ['produk_id' => $k['roti'], 'qty' => 10, 'harga_satuan' => 3_000]);
    jalankan(BeliStok::class, $k['bendahara'], ['produk_id' => $k['roti'], 'qty' => 10, 'harga_satuan' => 4_000]);
    expect(Produk::query()->find($k['roti'])->harga_pokok)->toBe(3_500);

    // Scan kartu (format UID berbeda tetap dikenali) → ringkasan saldo & sisa batas.
    $info = KartuSantri::ringkas(KartuSantri::cari('A1B2C3D4'), '2026-11-10');
    expect($info['saldo'])->toBe(100_000)->and($info['sisa_batas'])->toBe(50_000)->and($info)->not->toHaveKey('nik');

    $pj = jalankan(CatatPenjualan::class, $k['kasir'], ['outlet_id' => $k['toko'], 'metode' => 'saldo', 'kode_kartu' => 'a1-b2-c3-d4', 'item' => [['produk_id' => $k['roti'], 'qty' => 4]]]);
    expect($pj->data['total'])->toBe(20_000)->and($pj->data['santri']['saldo'])->toBe(80_000)->and($pj->data['santri']['sisa_batas'])->toBe(30_000)
        ->and(Produk::query()->find($k['roti'])->stok)->toBe(16)
        ->and(SaldoAkun::saldo(akunUji('5208')))->toBe(14_000) // HPP 4 × 3.500
        ->and(SaldoAkun::saldo(akunUji('2107')))->toBe(80_000);

    // Laundry (jasa) tanpa stok; total 35.000 > sisa batas 30.000 → ditolak.
    expect(fn () => jalankan(CatatPenjualan::class, $k['kasir'], ['outlet_id' => $k['laundry'], 'metode' => 'saldo', 'kode_kartu' => 'A1B2C3D4', 'item' => [['produk_id' => $k['cuci'], 'qty' => 5]]]))
        ->toThrow(ValidationException::class);
    jalankan(AturBatasBelanja::class, $k['bendahara'], ['santri_id' => $k['santri']->id, 'batas_harian' => 0]);
    jalankan(CatatPenjualan::class, $k['kasir'], ['outlet_id' => $k['laundry'], 'metode' => 'saldo', 'kode_kartu' => 'A1B2C3D4', 'item' => [['produk_id' => $k['cuci'], 'qty' => 5]]]);
    expect(SaldoSantri::saldo($k['santri']->id))->toBe(45_000);

    // Saldo tidak cukup.
    expect(fn () => jalankan(CatatPenjualan::class, $k['kasir'], ['outlet_id' => $k['toko'], 'metode' => 'saldo', 'kode_kartu' => 'A1B2C3D4', 'item' => [['produk_id' => $k['roti'], 'qty' => 10]]]))
        ->toThrow(ValidationException::class);

    // Pembatalan penjualan mengembalikan saldo & stok.
    $pid = jalankan(AjukanPembatalan::class, $k['bendahara'], ['subjek_type' => 'penjualan', 'subjek_id' => $pj->data['id'], 'alasan' => 'Salah scan barang di kasir'])->data['persetujuan_id'];
    jalankan(PutuskanPersetujuan::class, admin(), ['id' => $pid, 'keputusan' => 'setujui']);
    expect(SaldoSantri::saldo($k['santri']->id))->toBe(65_000)->and(Produk::query()->find($k['roti'])->stok)->toBe(20)
        ->and(jurnalSemuaSeimbang())->toBeTrue();
});

it('menolak kartu hilang, menghitung kembalian tunai, dan mencatat selisih opname', function () {
    hariUji('2026-11-10 08:00:00');
    coaUji();
    $k = siapkanKoperasi();
    app(Settings::class)->set('koperasi.batas_belanja_harian', 0);
    jalankan(BeliStok::class, $k['bendahara'], ['produk_id' => $k['roti'], 'qty' => 10, 'harga_satuan' => 3_000]);

    KartuRfid::query()->withoutGlobalScopes()->update(['status' => 'hilang']);
    expect(KartuSantri::cari('A1B2C3D4'))->toBeNull()
        ->and(fn () => jalankan(CatatPenjualan::class, $k['kasir'], ['outlet_id' => $k['toko'], 'metode' => 'saldo', 'kode_kartu' => 'A1B2C3D4', 'item' => [['produk_id' => $k['roti'], 'qty' => 1]]]))
        ->toThrow(ValidationException::class);

    $pj = jalankan(CatatPenjualan::class, $k['kasir'], ['outlet_id' => $k['toko'], 'metode' => 'tunai', 'uang_diterima' => 20_000, 'item' => [['produk_id' => $k['roti'], 'qty' => 3]]]);
    expect($pj->data['kembalian'])->toBe(5_000)->and(SaldoAkun::saldo(akunUji('4303')))->toBe(15_000);

    jalankan(OpnameStok::class, $k['bendahara'], ['produk_id' => $k['roti'], 'stok_fisik' => 5]); // buku 7 → kurang 2 × 3.000
    expect(Produk::query()->find($k['roti'])->stok)->toBe(5)
        ->and(SaldoAkun::saldo(akunUji('1301')))->toBe(15_000)
        ->and(jurnalSemuaSeimbang())->toBeTrue();
});

it('mematikan semua aksi koperasi saat flag koperasi nonaktif', function () {
    hariUji('2026-11-10 08:00:00');
    coaUji();
    $k = siapkanKoperasi();
    app(FeatureFlags::class)->set('koperasi', false);

    expect(jalankan(CatatPenjualan::class, $k['kasir'], ['outlet_id' => $k['laundry'], 'metode' => 'tunai', 'item' => [['produk_id' => $k['cuci'], 'qty' => 1]]])->isOk())->toBeFalse()
        ->and(jalankan(SimpanProduk::class, $k['bendahara'], ['outlet_id' => $k['toko'], 'kode' => 'X', 'nama' => 'X', 'harga_jual' => 1])->isOk())->toBeFalse();
});

it('layar kasir: pindai kartu menampilkan saldo & sisa batas, lalu bayar dengan saldo', function () {
    hariUji('2026-11-10 08:00:00');
    coaUji();
    $k = siapkanKoperasi();
    $t = jalankan(AjukanTopup::class, $k['bendahara'], ['santri_id' => $k['santri']->id, 'jumlah' => 60_000, 'metode' => 'tunai']);
    jalankan(VerifikasiTopup::class, $k['bendahara'], ['id' => $t->data['id'], 'setujui' => true]);
    jalankan(BeliStok::class, $k['bendahara'], ['produk_id' => $k['roti'], 'qty' => 5, 'harga_satuan' => 3_000]);

    masukSebagai($k['kasir']);
    $this->get('/admin/keuangan/kasir')->assertOk()->assertSee('Kasir Koperasi');

    Livewire\Livewire::test(KasirKoperasi::class)
        ->set('outletId', $k['toko'])
        ->set('kode', 'A1:B2:C3:D4')->call('pindai')
        ->assertSet('santri.saldo', 60_000)->assertSet('santri.sisa_batas', 50_000)
        ->assertSee('Rp60.000')
        ->call('tambah', $k['roti'])->call('tambah', $k['roti'])
        ->assertSee('Rp10.000')
        ->call('bayar')
        ->assertSet('keranjang', [])->assertSet('santri.saldo', 50_000);

    expect(SaldoSantri::saldo($k['santri']->id))->toBe(50_000);

    app(FeatureFlags::class)->set('koperasi', false);
    $this->get('/admin/keuangan/kasir')->assertForbidden();
});
