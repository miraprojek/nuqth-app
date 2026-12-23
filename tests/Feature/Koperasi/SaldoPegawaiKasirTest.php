<?php

use App\Actions\Absensi\DaftarkanKartuRfid;
use App\Actions\Koperasi\BukaShift;
use App\Actions\Koperasi\CatatPenjualan;
use App\Actions\Koperasi\TutupShift;
use App\Actions\Koperasi\VerifikasiShift;
use App\Actions\Reward\AjukanReward;
use App\Actions\Reward\AturPinPegawai;
use App\Actions\Reward\ResetPinPegawai;
use App\Actions\Reward\SetujuiReward;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Checkers\Keuangan\PapanKendali;
use App\Enums\Lampu;
use App\Filament\Pages\Keuangan\KasirKoperasi;
use App\Filament\Pages\SaldoSaya;
use App\Models\Jurnal;
use App\Models\KoperasiShift;
use App\Models\Penjualan;
use App\Models\Produk;
use App\Queries\Keuangan\SaldoAkun;
use App\Support\Keuangan\SaldoPegawai;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Tahap 12F-2 M4: membayar dengan Saldo Pegawai di kasir (D-217). */
beforeEach(fn () => hariUji('2026-12-10 08:00:00'));

const PIN_PEGAWAI = '246810';

/** @return array<string, mixed> tokoUji + pegawai ber-NIY, bersaldo 50.000, dan ber-PIN */
function pegawaiBelanjaUji(bool $pin = true): array
{
    $k = tokoUji();
    $k['pegawai'] = ustadzUji($k['unit'], 'Ustadz Ahmad');
    $k['pegawai']->forceFill(['niy' => 'NIY-0001'])->save();
    $id = jalankan(AjukanReward::class, $k['bendahara'], ['unit_id' => $k['unit']->id, 'sumber' => 'kinerja', 'alasan' => 'Reward bulanan', 'item' => [['pegawai_id' => $k['pegawai']->id, 'jumlah' => 50_000]]])->data['id'];
    jalankan(SetujuiReward::class, pengguna('mudir'), ['id' => $id, 'setujui' => true]);

    if ($pin) {
        jalankan(AturPinPegawai::class, $k['pegawai']->user, ['pin_baru' => PIN_PEGAWAI, 'pin_baru_confirmation' => PIN_PEGAWAI]);
    }

    return $k;
}

/** @param  array<string, mixed>  $ubah */
function belanjaPegawaiUji(array $k, array $ubah = []): ActionResult
{
    return jalankan(CatatPenjualan::class, $k['kasir'], ['outlet_id' => $k['toko'], 'metode' => 'saldo_pegawai', 'kode_kartu' => 'NIY-0001', 'pin_belanja' => PIN_PEGAWAI, 'item' => [['produk_id' => $k['roti'], 'qty' => 2]], ...$ubah]);
}

it('memotong saldo pegawai dan menjurnal dari utang saldo pegawai, sekali per kunci', function () {
    $k = pegawaiBelanjaUji();
    $kas = SaldoAkun::saldo(akunUji('1111'));
    $a = belanjaPegawaiUji($k, ['kunci' => 'P-1']);
    $b = belanjaPegawaiUji($k, ['kunci' => 'P-1']);

    expect($a->isOk())->toBeTrue()->and($b->data['id'])->toBe($a->data['id'])->and($a->data['pegawai']['saldo'])->toBe(40_000)->and($a->data['kembalian'])->toBe(0)
        ->and(Penjualan::query()->sole())->pegawai_id->toBe($k['pegawai']->id)->santri_id->toBeNull()->uang_diterima->toBe(0)
        ->and(SaldoPegawai::saldo($k['pegawai']->id))->toBe(40_000)->and(SaldoAkun::saldo(akunUji('2108')))->toBe(40_000)
        ->and(SaldoAkun::saldo(akunUji('4303')))->toBe(10_000)->and(SaldoAkun::saldo(akunUji('1111')))->toBe($kas)
        ->and(SaldoAkun::saldo(akunUji('1301')))->toBe((int) DB::table('produk')->sum('nilai_stok'))
        ->and(app(PapanKendali::class)->periksa('saldo_pegawai_subledger')->lampu)->toBe(Lampu::Hijau);

    // Dibatalkan: saldo dan stok kembali.
    expect(batalkanUji('penjualan', $a->data['id'], $k['bendahara'])->isOk())->toBeTrue()
        ->and(SaldoPegawai::saldo($k['pegawai']->id))->toBe(50_000)->and(SaldoAkun::saldo(akunUji('2108')))->toBe(50_000)
        ->and(Produk::query()->findOrFail($k['roti'])->stok)->toBe(20);
});

it('selalu meminta PIN, menghitung yang salah, dan mengunci setelah lima kali', function () {
    $k = pegawaiBelanjaUji(pin: false);
    expect(belanjaPegawaiUji($k)->message)->toContain('belum punya PIN');

    jalankan(AturPinPegawai::class, $k['pegawai']->user, ['pin_baru' => PIN_PEGAWAI, 'pin_baru_confirmation' => PIN_PEGAWAI]);
    expect(belanjaPegawaiUji($k, ['pin_belanja' => null])->message)->toContain('Masukkan PIN');

    foreach (range(1, 4) as $n) {
        expect(belanjaPegawaiUji($k, ['pin_belanja' => '000000'])->message)->toContain('Sisa percobaan '.(5 - $n));
    }

    expect(belanjaPegawaiUji($k, ['pin_belanja' => '000000'])->message)->toContain('terkunci')
        ->and(belanjaPegawaiUji($k)->message)->toContain('terkunci')->and(Penjualan::query()->count())->toBe(0);
    jalankan(ResetPinPegawai::class, $k['bendahara'], ['pegawai_id' => $k['pegawai']->id, 'tindakan' => 'buka_kunci']);
    expect(belanjaPegawaiUji($k)->isOk())->toBeTrue();
});

it('menolak saldo kurang, kartu tidak dikenal, dan pegawai nonaktif', function () {
    $k = pegawaiBelanjaUji();
    expect(fn () => belanjaPegawaiUji($k, ['item' => [['produk_id' => $k['roti'], 'qty' => 11]]]))->toThrow(ValidationException::class, 'Saldo tidak cukup')
        ->and(fn () => belanjaPegawaiUji($k, ['kode_kartu' => 'NIY-9999']))->toThrow(ValidationException::class, 'tidak dikenali')
        ->and(fn () => belanjaPegawaiUji($k, ['kode_kartu' => null]))->toThrow(ValidationException::class);

    $k['pegawai']->forceFill(['is_aktif' => false])->save();
    expect(fn () => belanjaPegawaiUji($k))->toThrow(ValidationException::class)->and(SaldoPegawai::saldo($k['pegawai']->id))->toBe(50_000);
});

it('tidak menambah kas shift dan tercetak di laporan shift', function () {
    $k = pegawaiBelanjaUji();
    $shift = jalankan(BukaShift::class, $k['kasir'], ['outlet_id' => $k['toko'], 'modal_awal' => 100_000])->data['id'];
    belanjaPegawaiUji($k);
    expect(jalankan(TutupShift::class, $k['kasir'], ['id' => $shift, 'kas_fisik' => 100_000])->data)->toMatchArray(['kas_sistem' => 100_000, 'selisih' => 0]);
    jalankan(VerifikasiShift::class, $k['bendahara'], ['id' => $shift]);
    $s = KoperasiShift::query()->sole();
    expect($s->data)->toMatchArray(['saldo_pegawai' => 10_000, 'saldo_pegawai_n' => 1, 'saldo' => 0, 'tunai' => 0]);

    // Laporan yang dibekukan sebelum tahap ini tidak punya angka saldo pegawai dan tetap harus tercetak.
    masukSebagai($k['bendahara']);
    $this->get("/admin/koperasi/dokumen/shift/{$shift}")->assertOk();
    $s->forceFill(['data' => collect($s->data)->except(['saldo_pegawai', 'saldo_pegawai_n'])->all()])->save();
    $this->get("/admin/koperasi/dokumen/shift/{$shift}")->assertOk();
    $this->get('/admin/koperasi/struk/'.Penjualan::query()->sole()->id)->assertOk()->assertSee('Saldo pegawai')->assertSee('Ustadz Ahmad');
});

it('dipindai di kasir dengan kartu RFID, tanpa menyimpan PIN di state', function () {
    $k = pegawaiBelanjaUji();
    jalankan(DaftarkanKartuRfid::class, Actor::system(), ['uid' => 'A1B2C3D4', 'pemilik_type' => 'pegawai', 'pemilik_id' => $k['pegawai']->id]);
    masukSebagai($k['kasir']);

    $l = Livewire::test(KasirKoperasi::class)->call('tambah', $k['roti'])->set('kode', 'A1B2C3D4')->call('pindai')
        ->assertSet('metode', 'saldo_pegawai')->assertSee('Ustadz Ahmad')->assertSee('Rp50.000')
        ->set('pin', '000000')->call('bayar')->assertSet('pin', '');
    expect(Penjualan::query()->count())->toBe(0);
    $l->set('pin', PIN_PEGAWAI)->call('bayar')->assertSet('pin', '')->assertSet('pegawai.saldo', 45_000);
    expect(Penjualan::query()->sole()->metode)->toBe('saldo_pegawai')->and(json_encode($l->instance()->all()))->not->toContain(PIN_PEGAWAI)->not->toContain('$2y$');

    // Dengan kartu masih terpasang, tunai dicatat sebagai pembeli umum.
    $l->call('tambah', $k['roti'])->set('metode', 'tunai')->set('uangDiterima', 5_000)->call('bayar');
    expect(Penjualan::query()->latest('id')->first())->metode->toBe('tunai')->pegawai_id->toBeNull()
        ->and(Jurnal::query()->where('sumber_type', 'penjualan')->count())->toBe(2);

    masukSebagai($k['pegawai']->user);
    Livewire::test(SaldoSaya::class)->assertSee('Belanja koperasi')->assertSee('Roti cokelat × 1')->assertSee('Rp45.000');
});
