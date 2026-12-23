<?php

use App\Actions\Koperasi\AturBatasBelanja;
use App\Actions\Koperasi\AturBatasWali;
use App\Actions\Koperasi\CatatPenjualan;
use App\Models\BatasBelanja;
use App\Models\User;
use App\Support\Keuangan\SaldoSantri;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Tahap 12F-1 M5: batas belanja dari wali dan kartu belanja di Portal (D-210). */
beforeEach(fn () => hariUji('2026-12-10 08:00:00'));

it('memberlakukan angka terkecil antara batas pondok dan wali', function (?int $pondok, ?int $wali, int $berlaku) {
    $k = tokoUji();
    $s = santriUji($k['unit']);
    $w = waliUji($s);

    if ($pondok !== null) {
        jalankan(AturBatasBelanja::class, $k['bendahara'], ['santri_id' => $s->id, 'batas_harian' => $pondok]);
    }

    jalankan(AturBatasWali::class, $w, ['santri_id' => $s->id, 'batas_wali' => $wali]);
    expect(SaldoSantri::batasHarian($s->id))->toBe($berlaku);
})->with([
    'bawaan pondok 50.000, wali kosong' => [null, null, 50_000],
    'wali lebih rendah dari bawaan' => [null, 10_000, 10_000],
    'wali tidak bisa menaikkan' => [20_000, 75_000, 20_000],
    'pondok tanpa batas, wali membatasi' => [0, 15_000, 15_000],
    'keduanya tanpa batas' => [0, null, 0],
]);

it('menolak batas di bawah Rp1.000 dan anak orang lain, lalu membatasi belanja saldo', function () {
    $k = tokoUji();
    $s = santriUji($k['unit']);
    $w = waliUji($s);
    isiSaldoUji($s);

    expect(fn () => jalankan(AturBatasWali::class, $w, ['santri_id' => $s->id, 'batas_wali' => 0]))->toThrow(ValidationException::class)
        ->and(fn () => jalankan(AturBatasWali::class, $w, ['santri_id' => santriUji($k['unit'])->id, 'batas_wali' => 5_000]))->toThrow(AuthorizationException::class);

    jalankan(AturBatasWali::class, $w, ['santri_id' => $s->id, 'batas_wali' => 5_000]);
    $beli = fn (string $metode) => jalankan(CatatPenjualan::class, $k['kasir'], ['outlet_id' => $k['toko'], 'metode' => $metode, 'santri_id' => $s->id, 'item' => [['produk_id' => $k['roti'], 'qty' => 2]]]);
    expect(fn () => $beli('saldo'))->toThrow(ValidationException::class)->and($beli('tunai')->isOk())->toBeTrue();
});

it('wali mengatur batas dan PIN dari Portal; santri hanya melihat', function () {
    $k = tokoUji();
    $akun = User::factory()->create();
    $akun->assignRole('santri');
    $s = santriUji($k['unit'], null, ['user_id' => $akun->id]);
    $w = waliUji($s);
    isiSaldoUji($s);
    jalankan(CatatPenjualan::class, $k['kasir'], ['outlet_id' => $k['toko'], 'metode' => 'saldo', 'santri_id' => $s->id, 'item' => [['produk_id' => $k['roti'], 'qty' => 2]]]);

    $this->actingAs(User::query()->findOrFail($w->userId));
    $this->get('/portal/tagihan')->assertOk()->assertSee('Rp90.000')->assertSee('2 × Roti')->assertSee('Top-up saldo')->assertSee('Belum diatur');
    $this->from('/portal/tagihan')->post('/portal/belanja/batas', ['batas_wali' => '12.500', 'santri_id' => 999])->assertRedirect();
    $this->from('/portal/tagihan')->post('/portal/belanja/pin', ['pin_baru' => '246810', 'pin_baru_confirmation' => '111111'])->assertSessionHasErrors('pin_baru');
    expect(session()->getOldInput('pin_baru'))->toBeNull();
    $this->from('/portal/tagihan')->post('/portal/belanja/pin', ['pin_baru' => '246810', 'pin_baru_confirmation' => '246810'])->assertSessionHasNoErrors();

    $b = BatasBelanja::query()->where('santri_id', $s->id)->sole();
    expect($b->batas_wali)->toBe(12_500)->and(Hash::check('246810', (string) $b->pin_hash))->toBeTrue();
    $this->get('/portal/tagihan')->assertSee('Rp12.500')->assertDontSee('246810');

    $this->actingAs($akun);
    $this->get('/portal/tagihan')->assertOk()->assertSee('Rp90.000')->assertDontSee('Simpan batas');
    $this->post('/portal/belanja/pin', ['pin_baru' => '111111', 'pin_baru_confirmation' => '111111'])->assertForbidden();
});
