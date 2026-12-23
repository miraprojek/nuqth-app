<?php

use App\Actions\Keuangan\PutuskanPersetujuan;
use App\Actions\Koperasi\BukaShift;
use App\Actions\Koperasi\CatatPenjualan;
use App\Actions\Koperasi\TutupShift;
use App\Actions\Koperasi\VerifikasiShift;
use App\Actions\Sistem\UbahPengaturan;
use App\Agent\Actor;
use App\Enums\StatusDokumen;
use App\Enums\StatusKoperasi;
use App\Filament\Pages\Keuangan\KasirKoperasi;
use App\Filament\Resources\ShiftKasir\Pages\ManageShiftKasir;
use App\Models\Jurnal;
use App\Models\KoperasiShift;
use App\Models\Outlet;
use App\Models\Penjualan;
use App\Models\Persetujuan;
use App\Models\User;
use App\Queries\Keuangan\SaldoAkun;
use App\Support\Settings;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Tahap 12F-1 M3: shift kasir, selisih laci, setoran, dan pembatalan lintas shift (D-206). */
beforeEach(fn () => hariUji('2026-12-10 08:00:00'));

/** @return array<string, mixed> tokoUji + shift terbuka bermodal 100.000 */
function shiftUji(): array
{
    $k = tokoUji();
    $k['shift'] = jalankan(BukaShift::class, $k['kasir'], ['outlet_id' => $k['toko'], 'modal_awal' => 100_000])->data['id'];
    $k['kas'] = Outlet::query()->withoutGlobalScopes()->findOrFail($k['toko'])->akun_kas_id;

    return $k;
}

function jualTunai(array $k, int $qty = 1, ?User $kasir = null)
{
    return jalankan(CatatPenjualan::class, $kasir ?? $k['kasir'], ['outlet_id' => $k['toko'], 'metode' => 'tunai', 'item' => [['produk_id' => $k['roti'], 'qty' => $qty]]]);
}

it('membatasi satu shift terbuka per outlet dan hanya kasirnya yang menjual', function () {
    $k = shiftUji();
    $lain = pengguna('kasir_koperasi', [$k['unit']]);

    expect(jalankan(BukaShift::class, $lain, ['outlet_id' => $k['toko'], 'modal_awal' => 0])->isOk())->toBeFalse()
        ->and(jualTunai($k, 1, $lain)->isOk())->toBeFalse()
        ->and(jualTunai($k)->isOk())->toBeTrue()
        ->and(Penjualan::query()->sole()->shift_id)->toBe($k['shift'])
        ->and(fn () => jalankan(TutupShift::class, $lain, ['id' => $k['shift'], 'kas_fisik' => 105_000]))->toThrow(AuthorizationException::class);
});

it('membekukan selisih dan memposting satu jurnal seimbang saat diverifikasi orang lain', function (int $fisik, int $selisih) {
    $k = shiftUji();
    jualTunai($k, 4); // 20.000
    $setoran = 50_000;
    $bank = akunUji('1112')->id;
    $kasAwal = SaldoAkun::bersih($k['kas'], '2026-12-31');
    $tutup = jalankan(TutupShift::class, $k['kasir'], ['id' => $k['shift'], 'kas_fisik' => $fisik, 'setoran' => $setoran, 'akun_setoran_id' => $bank, 'catatan_kasir' => 'Sudah dihitung dua kali']);
    expect($tutup->data['selisih'])->toBe($selisih)->and($tutup->data['kas_sistem'])->toBe(120_000);

    expect(fn () => jalankan(VerifikasiShift::class, $k['kasir'], ['id' => $k['shift']]))->toThrow(AuthorizationException::class);
    expect(jalankan(VerifikasiShift::class, $k['bendahara'], ['id' => $k['shift']])->isOk())->toBeTrue()
        ->and(jalankan(VerifikasiShift::class, $k['bendahara'], ['id' => $k['shift']])->isOk())->toBeFalse()
        ->and(jalankan(TutupShift::class, $k['kasir'], ['id' => $k['shift'], 'kas_fisik' => 120_000])->isOk())->toBeFalse();

    $jurnal = Jurnal::query()->where('sumber_type', 'koperasi_shift')->with('baris')->get();
    expect($jurnal)->toHaveCount(1)
        ->and($jurnal[0]->baris->sum('debit'))->toBe($jurnal[0]->baris->sum('kredit'))
        ->and(SaldoAkun::bersih($k['kas'], '2026-12-31') - $kasAwal)->toBe($selisih - $setoran)
        ->and((int) $jurnal[0]->baris->where('akun_id', akunUji('5206')->id)->sum(fn ($b) => $b->debit - $b->kredit))->toBe(-$selisih)
        ->and(KoperasiShift::query()->sole()->data)->toMatchArray(['selisih' => $selisih, 'tunai' => 20_000, 'setoran' => $setoran, 'jurnal' => $jurnal[0]->nomor]);
})->with(['kurang' => [118_500, -1_500], 'lebih' => [120_700, 700], 'pas' => [120_000, 0]]);

it('tidak menjurnal shift pas tanpa setoran dan mewajibkan catatan bila berselisih', function () {
    $k = shiftUji();
    expect(fn () => jalankan(TutupShift::class, $k['kasir'], ['id' => $k['shift'], 'kas_fisik' => 99_000]))->toThrow(ValidationException::class)
        ->and(fn () => jalankan(TutupShift::class, $k['kasir'], ['id' => $k['shift'], 'kas_fisik' => 100_000, 'setoran' => 100_001, 'akun_setoran_id' => akunUji('1112')->id]))->toThrow(ValidationException::class)
        ->and(fn () => jalankan(TutupShift::class, $k['kasir'], ['id' => $k['shift'], 'kas_fisik' => 100_000, 'setoran' => 1_000, 'akun_setoran_id' => $k['kas']]))->toThrow(ValidationException::class);

    // 1 × 50.000 + 25 × 2.000
    jalankan(TutupShift::class, $k['kasir'], ['id' => $k['shift'], 'pecahan' => [50_000 => 1, 2_000 => 25]]);
    jalankan(VerifikasiShift::class, $k['bendahara'], ['id' => $k['shift']]);

    expect(KoperasiShift::query()->sole())->kas_fisik->toBe(100_000)->jurnal_id->toBeNull()->status->toBe(StatusKoperasi::Diverifikasi);
});

it('membebankan pengembalian tunai ke shift yang sedang terbuka', function () {
    $k = shiftUji();
    $pj = jualTunai($k, 2)->data['id']; // 10.000
    jalankan(TutupShift::class, $k['kasir'], ['id' => $k['shift'], 'kas_fisik' => 110_000]);
    $mudir = pengguna('mudir');

    // Tidak ada shift terbuka: persetujuan gagal, penjualan tetap utuh.
    expect(fn () => batalkanUji('penjualan', $pj, $k['bendahara'], $mudir))->toThrow(ValidationException::class);
    expect(Penjualan::query()->findOrFail($pj)->status)->toBe(StatusDokumen::Selesai);

    $baru = jalankan(BukaShift::class, $k['kasir'], ['outlet_id' => $k['toko'], 'modal_awal' => 110_000])->data['id'];
    jalankan(PutuskanPersetujuan::class, $mudir, ['id' => Persetujuan::query()->sole()->id, 'keputusan' => 'setujui']);

    expect(Penjualan::query()->findOrFail($pj))->batal_shift_id->toBe($baru)->shift_id->toBe($k['shift'])
        ->and(jalankan(TutupShift::class, $k['kasir'], ['id' => $baru, 'kas_fisik' => 100_000])->data)->toMatchArray(['kas_sistem' => 100_000, 'selisih' => 0])
        ->and(KoperasiShift::query()->findOrFail($k['shift'])->kas_sistem)->toBe(110_000);
});

it('menolak penjualan tanpa shift hanya bila pengaturan wajib shift menyala', function () {
    $k = tokoUji();
    expect(jualTunai($k)->isOk())->toBeTrue();
    jalankan(UbahPengaturan::class, Actor::system(), ['values' => ['koperasi' => ['wajib_shift' => true]]]);
    app()->forgetInstance(Settings::class);
    expect(jualTunai($k)->message)->toContain('Buka shift');
});

it('kasir membuka dan menutup shift dari layar, bendahara memverifikasi dari tabel', function () {
    $k = tokoUji();
    masukSebagai($k['kasir']);
    $h = Livewire::test(KasirKoperasi::class)->assertSee('Belum ada shift')->callAction('bukaShift', ['modal_awal' => 100_000])->assertHasNoFormErrors()->assertSee('Shift terbuka');
    $h->call('tambah', $k['roti'])->set('metode', 'tunai')->set('uangDiterima', 5_000)->call('bayar')
        ->callAction('tutupShift', ['pecahan' => [100_000 => 1, 5_000 => 1]])->assertHasNoFormErrors()->assertSee('Belum ada shift');
    $s = KoperasiShift::query()->sole();
    expect($s)->selisih->toBe(0)->kas_fisik->toBe(105_000);
    Livewire::test(ManageShiftKasir::class)->assertActionHidden(TestAction::make('verifikasi')->table($s));

    masukSebagai($k['bendahara']);
    Livewire::test(ManageShiftKasir::class)->assertCanSeeTableRecords([$s])->callAction(TestAction::make('verifikasi')->table($s))->assertHasNoFormErrors();
    expect($s->refresh()->status)->toBe(StatusKoperasi::Diverifikasi);

    masukSebagai(pengguna('kasir_koperasi', [unit('SMP', 'smp')]));
    Livewire::test(ManageShiftKasir::class)->assertCanNotSeeTableRecords([$s]);
});
