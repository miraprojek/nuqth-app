<?php

use App\Actions\Absensi\DaftarkanKartuRfid;
use App\Actions\Koperasi\AturPinBelanja;
use App\Actions\Koperasi\CatatPenjualan;
use App\Actions\Koperasi\ResetPinBelanja;
use App\Actions\Koperasi\SimpanProduk;
use App\Actions\Sistem\UbahPengaturan;
use App\Agent\Actor;
use App\Filament\Pages\Keuangan\KasirKoperasi;
use App\Filament\Resources\Produk\Pages\ManageProduk;
use App\Filament\Resources\Santri\Pages\ViewSantri;
use App\Models\BatasBelanja;
use App\Models\Penjualan;
use App\Models\Produk;
use App\Models\Santri;
use App\Support\Keuangan\SaldoSantri;
use App\Support\Settings;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Tahap 12F-1 M2: kasir idempoten, pindai terpadu, PIN belanja, struk, dan label (D-205, D-209). */
beforeEach(fn () => hariUji('2026-12-10 08:00:00'));

/** @return array<string, mixed> tokoUji + santri bersaldo + wali */
function kasirUji(?string $pin = null): array
{
    $k = tokoUji();
    $k['santri'] = santriUji($k['unit'], kelasUji($k['unit']));
    $k['wali'] = waliUji($k['santri']);
    isiSaldoUji($k['santri']);

    if ($pin !== null) {
        jalankan(AturPinBelanja::class, $k['wali'], ['santri_id' => $k['santri']->id, 'pin_baru' => $pin, 'pin_baru_confirmation' => $pin]);
    }

    return $k;
}

function belanja(array $k, array $tambahan = []): array
{
    return [...['outlet_id' => $k['toko'], 'metode' => 'saldo', 'santri_id' => $k['santri']->id, 'item' => [['produk_id' => $k['roti'], 'qty' => 1]]], ...$tambahan];
}

it('mencatat satu transaksi untuk kunci yang sama dan menolak isi berbeda', function () {
    $k = kasirUji();
    $a = jalankan(CatatPenjualan::class, $k['kasir'], belanja($k, ['kunci' => 'K-1']));
    $b = jalankan(CatatPenjualan::class, $k['kasir'], belanja($k, ['kunci' => 'K-1']));
    $c = jalankan(CatatPenjualan::class, $k['kasir'], belanja($k, ['kunci' => 'K-1', 'item' => [['produk_id' => $k['roti'], 'qty' => 2]]]));

    expect($b->data['id'])->toBe($a->data['id'])
        ->and($c->isOk())->toBeFalse()
        ->and(Penjualan::query()->count())->toBe(1)
        ->and(SaldoSantri::saldo($k['santri']->id))->toBe(95_000)
        ->and(Produk::query()->findOrFail($k['roti'])->stok)->toBe(19);
});

it('menghitung PIN salah, mengunci 15 menit setelah 5 kali, lalu membuka sendiri', function () {
    $k = kasirUji('246810');
    $baris = fn () => BatasBelanja::query()->where('santri_id', $k['santri']->id)->sole();
    $bayar = fn (?string $pin) => jalankan(CatatPenjualan::class, $k['kasir'], belanja($k, ['pin_belanja' => $pin]));

    // Tanpa PIN diminta, tetapi tidak dihitung sebagai percobaan.
    expect($bayar(null)->isOk())->toBeFalse()->and($baris()->pin_gagal)->toBe(0);

    foreach (range(1, 4) as $n) {
        expect($bayar('111111')->isOk())->toBeFalse()->and($baris()->pin_gagal)->toBe($n);
    }

    // PIN benar mengembalikan hitungan ke nol.
    expect($bayar('246810')->isOk())->toBeTrue()->and($baris()->pin_gagal)->toBe(0);

    foreach (range(1, 5) as $n) {
        $bayar('salah');
    }

    expect($bayar('246810')->message)->toContain('08.15')
        ->and(jalankan(CatatPenjualan::class, $k['kasir'], belanja($k, ['metode' => 'tunai']))->isOk())->toBeTrue();

    hariUji('2026-12-10 08:15:01');
    expect($bayar('111111')->isOk())->toBeFalse()->and($baris()->pin_gagal)->toBe(1)
        ->and($bayar('246810')->isOk())->toBeTrue()
        ->and(Penjualan::query()->where('metode', 'saldo')->count())->toBe(2);
});

it('menolak bayar saldo tanpa PIN hanya bila pengaturan wajib PIN menyala', function () {
    $k = kasirUji();
    expect(jalankan(CatatPenjualan::class, $k['kasir'], belanja($k))->isOk())->toBeTrue();

    jalankan(UbahPengaturan::class, Actor::system(), ['values' => ['koperasi' => ['wajib_pin' => true]]]);
    app()->forgetInstance(Settings::class);

    expect(jalankan(CatatPenjualan::class, $k['kasir'], belanja($k))->message)->toContain('belum punya PIN')
        ->and(jalankan(CatatPenjualan::class, $k['kasir'], belanja($k, ['metode' => 'tunai']))->isOk())->toBeTrue();
});

it('membatasi siapa yang boleh memasang dan mereset PIN', function () {
    $k = kasirUji('246810');
    $id = $k['santri']->id;
    $lain = waliUji(santriUji($k['unit']));
    $asing = pengguna('admin_unit', [unit('SMP', 'smp')]);

    expect(fn () => jalankan(AturPinBelanja::class, $lain, ['santri_id' => $id, 'pin_baru' => '111111', 'pin_baru_confirmation' => '111111']))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(ResetPinBelanja::class, $k['kasir'], ['santri_id' => $id, 'tindakan' => 'hapus']))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(ResetPinBelanja::class, $asing, ['santri_id' => $id, 'tindakan' => 'hapus']))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(AturPinBelanja::class, $k['wali'], ['santri_id' => $id, 'pin_baru' => '12345a', 'pin_baru_confirmation' => '12345a']))->toThrow(ValidationException::class)
        ->and(jalankan(ResetPinBelanja::class, pengguna('admin_unit', [$k['unit']]), ['santri_id' => $id, 'tindakan' => 'ganti', 'pin_baru' => '135791'])->isOk())->toBeTrue()
        ->and(jalankan(CatatPenjualan::class, $k['kasir'], belanja($k, ['pin_belanja' => '135791']))->isOk())->toBeTrue()
        ->and(jalankan(ResetPinBelanja::class, $k['bendahara'], ['santri_id' => $id, 'tindakan' => 'hapus'])->isOk())->toBeTrue()
        ->and(BatasBelanja::query()->where('santri_id', $id)->value('pin_hash'))->toBeNull();
});

it('tidak pernah menulis angka PIN ke audit', function () {
    $k = kasirUji('246810');
    jalankan(CatatPenjualan::class, $k['kasir'], belanja($k, ['pin_belanja' => '246810']));
    jalankan(ResetPinBelanja::class, $k['bendahara'], ['santri_id' => $k['santri']->id, 'tindakan' => 'ganti', 'pin_baru' => '135791']);

    $isi = json_encode(DB::table('audit_logs')->get());
    expect($isi)->not->toContain('246810')->not->toContain('135791')->not->toContain('$2y$');
});

it('kasir: barcode menang atas kartu, kartu tetap bisa dicari, PIN hilang dari state, struk tersedia', function () {
    $k = kasirUji('246810');
    // UID kartu sengaja sama dengan barcode produk.
    jalankan(DaftarkanKartuRfid::class, Actor::system(), ['uid' => '12345678', 'pemilik_type' => 'santri', 'pemilik_id' => $k['santri']->id]);
    jalankan(SimpanProduk::class, $k['bendahara'], ['id' => $k['air'], 'outlet_id' => $k['toko'], 'kode' => 'AIR', 'barcode' => '12345678', 'nama' => 'Air mineral', 'harga_jual' => 4_000]);
    masukSebagai($k['kasir']);

    $h = Livewire::test(KasirKoperasi::class)
        ->set('kode', '12345678')->call('pindai')->assertSet('keranjang', [$k['air'] => 1])->assertSet('santri', null)
        ->set('kode', 'rt01')->call('pindai')->assertSet('keranjang', [$k['air'] => 1, $k['roti'] => 1])
        ->set('kode', '12345678')->call('pindai', true)->assertSet('santri.nama', $k['santri']->nama)->assertSet('santri.rombel', '7A')->assertSee('PIN belanja');

    expect(json_encode($h->snapshot))->not->toContain('pin_hash')->not->toContain('$2y$');

    $h->set('pin', '999999')->call('bayar')->assertSet('pin', '')->assertSet('struk', null)
        ->set('pin', '246810')->call('bayar')->assertSet('pin', '')->assertSet('keranjang', [])->assertSet('santri.saldo', 91_000)
        ->assertSee('Cetak struk');

    $this->get(route('filament.admin.koperasi.struk', ['penjualan' => $h->get('struk.id')]))->assertOk()->assertSee('Air mineral')->assertSee('Rp9.000');
});

it('menampilkan foto lewat tautan bertanda tangan dan inisial bila foto kosong', function () {
    Storage::fake('local');
    $k = kasirUji();
    masukSebagai($k['kasir']);
    $kasir = fn () => Livewire::test(KasirKoperasi::class)->set('kode', $k['santri']->nis)->call('pindai');
    $kasir()->assertSet('fotoUrl', null)->assertSeeHtml('nq-pos-inisial');

    Storage::disk('local')->put('foto/santri/uji.jpg', UploadedFile::fake()->image('uji.jpg', 300, 400)->getContent());
    Santri::query()->withoutGlobalScopes()->whereKey($k['santri']->id)->update(['foto' => 'foto/santri/uji.jpg']);
    $url = $kasir()->get('fotoUrl');

    $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get(strtok($url, '?'))->assertForbidden();
    masukSebagai(pengguna('ustadz', [$k['unit']]));
    $this->get($url)->assertForbidden();
});

it('mencetak label dan menyembunyikan struk outlet unit lain', function () {
    $k = kasirUji();
    $pj = jalankan(CatatPenjualan::class, $k['kasir'], belanja($k));
    masukSebagai($k['bendahara']);

    Livewire::test(ManageProduk::class)->filterTable('menipis')->assertCanNotSeeTableRecords([Produk::query()->findOrFail($k['roti'])]);
    $this->get(route('filament.admin.koperasi.label', ['produk' => "{$k['roti']},{$k['air']}", 'salinan' => 2]))->assertOk()
        ->assertSee('8991234567890')->assertSee('AIR')->assertSee('<svg', false);

    masukSebagai(pengguna('kasir_koperasi', [unit('SMP', 'smp')]));
    $this->get(route('filament.admin.koperasi.struk', ['penjualan' => $pj->data['id']]))->assertNotFound();
});

it('membuka modal PIN di halaman santri hanya untuk pemegang izin reset', function () {
    $k = kasirUji('246810');
    masukSebagai($k['bendahara']);
    Livewire::test(ViewSantri::class, ['record' => $k['santri']->getRouteKey()])
        ->callAction(TestAction::make('pinBelanja'), ['tindakan' => 'hapus'])->assertHasNoFormErrors();
    expect(BatasBelanja::query()->where('santri_id', $k['santri']->id)->value('pin_hash'))->toBeNull();

    masukSebagai(pengguna('wakil_kurikulum', [$k['unit']]));
    Livewire::test(ViewSantri::class, ['record' => $k['santri']->getRouteKey()])->assertActionHidden('pinBelanja');
});

it('menolak NIS yang dipakai dua unit dan tetap menerima QR', function () {
    $k = kasirUji();
    $nis = (string) $k['santri']->nis;
    $kembar = santriUji(unit('SMK', 'smk'), null, ['nis' => $nis]);
    $bayar = fn (string $kode) => jalankan(CatatPenjualan::class, $k['kasir'], belanja($k, ['santri_id' => null, 'kode_kartu' => $kode]));

    expect(fn () => $bayar($nis))->toThrow(ValidationException::class, 'dipakai lebih dari satu')
        ->and(Penjualan::query()->count())->toBe(0);

    $this->actingAs($k['kasir']);
    Livewire::test(KasirKoperasi::class)->set('outletId', $k['toko'])->set('kode', $nis)->call('pindai')
        ->assertNotified('NIS tidak unik')->assertSet('santri', null)->assertSet('pegawai', null)
        ->set('kode', $k['santri']->isiQr())->call('pindai')->assertSet('santri.santri_id', $k['santri']->id);

    expect($bayar($k['santri']->isiQr())->isOk())->toBeTrue();

    // Kembarannya tidak aktif lagi: NIS kembali menunjuk satu orang.
    $kembar->forceFill(['status' => 'keluar'])->save();
    expect($bayar($nis)->isOk())->toBeTrue()
        ->and(SaldoSantri::saldo($k['santri']->id))->toBe(90_000);
});
