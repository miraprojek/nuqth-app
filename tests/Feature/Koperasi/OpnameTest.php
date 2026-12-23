<?php

use App\Actions\Koperasi\AjukanOpname;
use App\Actions\Koperasi\BatalkanOpname;
use App\Actions\Koperasi\CatatHitungan;
use App\Actions\Koperasi\CatatPenjualan;
use App\Actions\Koperasi\MulaiOpname;
use App\Actions\Koperasi\SahkanOpname;
use App\Enums\StatusKoperasi;
use App\Filament\Resources\StockOpname\Pages\HitungOpname;
use App\Filament\Resources\StockOpname\Pages\ManageStockOpname;
use App\Models\Jurnal;
use App\Models\KoperasiOpname;
use App\Models\Produk;
use App\Queries\Keuangan\SaldoAkun;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

/** Tahap 12F-1 M5: sesi stock opname (D-208). */
beforeEach(fn () => hariUji('2026-12-10 08:00:00'));

/** @return array<string, mixed> tokoUji + opname: roti 18 (buku 20), air 21 (buku 20) */
function opnameUji(): array
{
    $k = tokoUji();
    $k['opname'] = jalankan(MulaiOpname::class, $k['kasir'], ['outlet_id' => $k['toko']])->data['id'];
    jalankan(CatatHitungan::class, $k['kasir'], ['id' => $k['opname'], 'produk_id' => $k['roti'], 'stok_fisik' => 18]);
    jalankan(CatatHitungan::class, $k['kasir'], ['id' => $k['opname'], 'produk_id' => $k['air'], 'stok_fisik' => 21, 'catatan' => 'Salah rak']);

    return $k;
}

it('mengesahkan sekali dengan satu jurnal, oleh orang yang tidak menghitung', function () {
    $k = opnameUji();
    $mudir = pengguna('mudir');
    expect(jalankan(MulaiOpname::class, $k['kasir'], ['outlet_id' => $k['toko']])->isOk())->toBeFalse()
        ->and(jalankan(SahkanOpname::class, $mudir, ['id' => $k['opname'], 'setujui' => true])->isOk())->toBeFalse();

    // Bendahara ikut menghitung → tidak boleh mengesahkan.
    jalankan(CatatHitungan::class, $k['bendahara'], ['id' => $k['opname'], 'produk_id' => $k['roti'], 'stok_fisik' => 18]);
    jalankan(AjukanOpname::class, $k['kasir'], ['id' => $k['opname']]);
    expect(jalankan(CatatHitungan::class, $k['kasir'], ['id' => $k['opname'], 'produk_id' => $k['roti'], 'stok_fisik' => 1])->isOk())->toBeFalse()
        ->and(fn () => jalankan(SahkanOpname::class, $k['kasir'], ['id' => $k['opname'], 'setujui' => true]))->toThrow(AuthorizationException::class)
        ->and(jalankan(SahkanOpname::class, $k['bendahara'], ['id' => $k['opname'], 'setujui' => true])->isOk())->toBeFalse();

    // roti −2 × 3.000, air +1 × 2.000 = −4.000
    expect(jalankan(SahkanOpname::class, $mudir, ['id' => $k['opname'], 'setujui' => true])->data['nilai_selisih'])->toBe(-4_000)
        ->and(jalankan(SahkanOpname::class, $mudir, ['id' => $k['opname'], 'setujui' => true])->isOk())->toBeFalse()
        ->and(Jurnal::query()->where('sumber_type', 'koperasi_opname')->count())->toBe(1)
        ->and(Produk::query()->findOrFail($k['roti'])->stok)->toBe(18)
        ->and((int) Produk::query()->sum('nilai_stok'))->toBe(SaldoAkun::bersih(akunUji('1301')->id))
        ->and(SaldoAkun::bersih(akunUji('5209')->id))->toBe(4_000);

    $data = KoperasiOpname::query()->sole()->data;
    expect($data)->toMatchArray(['dihitung' => 2, 'cocok' => 0, 'nilai_kurang' => -6_000, 'nilai_lebih' => 2_000, 'nilai_selisih' => -4_000, 'pengesah' => $mudir->name])
        ->and(jalankan(MulaiOpname::class, $k['kasir'], ['outlet_id' => $k['toko']])->isOk())->toBeTrue();
});

it('mewajibkan hitung ulang bila stok berubah sebelum disahkan', function () {
    $k = opnameUji();
    jalankan(AjukanOpname::class, $k['kasir'], ['id' => $k['opname']]);
    jalankan(CatatPenjualan::class, $k['kasir'], ['outlet_id' => $k['toko'], 'metode' => 'tunai', 'item' => [['produk_id' => $k['roti'], 'qty' => 1]]]);

    $hasil = jalankan(SahkanOpname::class, pengguna('mudir'), ['id' => $k['opname'], 'setujui' => true]);
    $o = KoperasiOpname::query()->with('item')->sole();
    expect($hasil->isOk())->toBeFalse()->and($hasil->message)->toContain('Stok berubah')
        ->and($o->status)->toBe(StatusKoperasi::Hitung)
        ->and($o->item->where('hitung_ulang', true)->pluck('produk_id')->all())->toBe([$k['roti']])
        ->and(jalankan(AjukanOpname::class, $k['kasir'], ['id' => $o->id])->isOk())->toBeFalse()
        ->and(Produk::query()->findOrFail($k['air'])->stok)->toBe(20);

    jalankan(CatatHitungan::class, $k['kasir'], ['id' => $o->id, 'produk_id' => $k['roti'], 'stok_fisik' => 17]);
    jalankan(AjukanOpname::class, $k['kasir'], ['id' => $o->id]);
    expect(jalankan(SahkanOpname::class, pengguna('mudir'), ['id' => $o->id, 'setujui' => true])->isOk())->toBeTrue();
});

it('membatalkan sesi tanpa mengubah stok dan menjaga cakupan unit', function () {
    $k = opnameUji();
    expect(fn () => jalankan(CatatHitungan::class, pengguna('kasir_koperasi', [unit('SMP', 'smp')]), ['id' => $k['opname'], 'produk_id' => $k['roti'], 'stok_fisik' => 1]))->toThrow(AuthorizationException::class);
    jalankan(BatalkanOpname::class, $k['kasir'], ['id' => $k['opname'], 'catatan' => 'Salah outlet']);
    expect(KoperasiOpname::query()->sole())->status->toBe(StatusKoperasi::Batal)->kunci_aktif->toBeNull()
        ->and(Produk::query()->findOrFail($k['roti'])->stok)->toBe(20);
});

it('menghitung dari HP dengan pindai, lalu mengesahkan dari layar yang sama', function () {
    $k = tokoUji();
    masukSebagai($k['kasir']);
    Livewire::test(ManageStockOpname::class)->callAction(TestAction::make('mulai')->table(), ['outlet_id' => $k['toko']])->assertHasNoFormErrors()->assertRedirect();
    $o = KoperasiOpname::query()->sole();

    $h = Livewire::test(HitungOpname::class, ['record' => $o->id])->set('kode', '8991234567890')->call('pindai')->assertSet('produkId', $k['roti'])
        ->call('simpan')->assertHasErrors('fisik')->set('fisik', 19)->call('simpan')->assertSet('produkId', null)->assertSee('Kurang 1')
        ->set('saring', 'belum')->assertDontSee('Kurang 1')->callAction('ajukan')->assertSee('Menunggu pengesahan')->assertActionHidden('sahkan');

    masukSebagai(pengguna('mudir'));
    Livewire::test(HitungOpname::class, ['record' => $o->id])->callAction('sahkan')->assertSee('Disahkan');
    expect(Produk::query()->findOrFail($k['roti'])->stok)->toBe(19);
});
