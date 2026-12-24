<?php

use App\Accounting\TutupBuku;
use App\Actions\Koperasi\CatatPenjualan;
use App\Actions\Koperasi\SahkanShu;
use App\Actions\Koperasi\SusunShu;
use App\Actions\Reward\AjukanReward;
use App\Actions\Reward\AturPinPegawai;
use App\Actions\Reward\ResetPinPegawai;
use App\Actions\Reward\SetujuiReward;
use App\Checkers\Keuangan\PapanKendali;
use App\Enums\Lampu;
use App\Enums\StatusDokumen;
use App\Filament\Pages\SaldoSaya;
use App\Filament\Resources\RewardPegawai\Pages\ManageRewardPegawai;
use App\Models\Jurnal;
use App\Models\Pegawai;
use App\Models\PegawaiBelanja;
use App\Models\RewardPegawai;
use App\Queries\Keuangan\SaldoAkun;
use App\Support\Keuangan\SaldoPegawai;
use App\Support\Koperasi\AlokasiShu;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;

/** Tahap 12F-2 M3: reward, saldo pegawai, dan PIN pegawai (D-216, D-217). */
beforeEach(fn () => hariUji('2026-12-10 08:00:00'));

/** @return array<string, mixed> tokoUji + dua ustadz di unit yang sama + mudir */
function rewardUji(): array
{
    $k = tokoUji();

    return [...$k, 'a' => ustadzUji($k['unit'], 'Ustadz Ahmad'), 'b' => ustadzUji($k['unit'], 'Ustadzah Aisyah'), 'mudir' => pengguna('mudir')];
}

/** @param  array<int, int>  $item  pegawai_id → jumlah */
function ajukanRewardUji(array $k, array $item, array $ubah = []): mixed
{
    return jalankan(AjukanReward::class, $k['bendahara'], ['unit_id' => $k['unit']->id, 'sumber' => 'kinerja', 'alasan' => 'Pembimbing lomba terbaik',
        'item' => collect($item)->map(fn (int $jumlah, int $id): array => ['pegawai_id' => $id, 'jumlah' => $jumlah])->values()->all(), ...$ubah]);
}

it('menjurnal reward sekali dan menambah saldo tiap penerima setelah disetujui', function () {
    $k = rewardUji();
    $id = ajukanRewardUji($k, [$k['a']->id => 100_000, $k['b']->id => 50_000])->data['id'];
    expect(SaldoPegawai::saldo($k['a']->id))->toBe(0)->and(Jurnal::query()->where('sumber_type', 'reward_pegawai')->exists())->toBeFalse();

    expect(jalankan(SetujuiReward::class, $k['mudir'], ['id' => $id, 'setujui' => true])->isOk())->toBeTrue()
        ->and(jalankan(SetujuiReward::class, $k['mudir'], ['id' => $id, 'setujui' => true])->isOk())->toBeFalse()
        ->and(SaldoPegawai::saldo($k['a']->id))->toBe(100_000)->and(SaldoPegawai::saldo($k['b']->id))->toBe(50_000)
        ->and(SaldoAkun::saldo(akunUji('5107')))->toBe(150_000)->and(SaldoAkun::saldo(akunUji('2108')))->toBe(150_000)
        ->and(app(PapanKendali::class)->periksa('saldo_pegawai_subledger')->lampu)->toBe(Lampu::Hijau);

    // Ditolak = tanpa jurnal dan tanpa saldo.
    $tolak = ajukanRewardUji($k, [$k['a']->id => 10_000])->data['id'];
    expect(jalankan(SetujuiReward::class, $k['mudir'], ['id' => $tolak, 'setujui' => false, 'catatan' => 'Belum memenuhi syarat'])->isOk())->toBeTrue()
        ->and(RewardPegawai::query()->findOrFail($tolak)->status)->toBe(StatusDokumen::Ditolak)
        ->and(SaldoAkun::saldo(akunUji('2108')))->toBe(150_000);
});

it('menolak pemutus yang mengajukan atau menerima, dan penerima di luar unit', function () {
    $k = rewardUji();
    $k['bendahara']->givePermissionTo('reward.setujui');
    $k['a']->user->givePermissionTo('reward.setujui');
    $k['a']->user->units()->sync([$k['unit']->id]);
    $id = ajukanRewardUji($k, [$k['a']->id => 100_000])->data['id'];

    expect(jalankan(SetujuiReward::class, $k['bendahara']->fresh(), ['id' => $id, 'setujui' => true])->message)->toContain('pengajunya')
        ->and(jalankan(SetujuiReward::class, $k['a']->user->fresh(), ['id' => $id, 'setujui' => true])->message)->toContain('penerima')
        ->and(fn () => jalankan(SetujuiReward::class, $k['kasir'], ['id' => $id, 'setujui' => true]))->toThrow(AuthorizationException::class)
        ->and(SaldoPegawai::saldo($k['a']->id))->toBe(0);

    $smp = unit('SMP', 'smp');
    $luar = ustadzUji($smp, 'Ustadz SMP');
    $yayasan = Pegawai::query()->findOrFail(ustadzUji($k['unit'], 'Pegawai Yayasan')->id);
    $yayasan->forceFill(['unit_id' => null])->save();
    $terbatas = pengguna('ustadz', [$smp]);
    $terbatas->givePermissionTo('reward.ajukan', 'reward.setujui');
    expect(fn () => ajukanRewardUji($k, [$luar->id => 1_000]))->toThrow(ValidationException::class)
        ->and(ajukanRewardUji($k, [$yayasan->id => 1_000])->isOk())->toBeTrue()
        ->and(fn () => ajukanRewardUji([...$k, 'bendahara' => $terbatas->fresh()], [$k['a']->id => 1_000]))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(SetujuiReward::class, $terbatas->fresh(), ['id' => $id, 'setujui' => true]))->toThrow(AuthorizationException::class);
});

it('membatalkan reward hanya selama saldonya utuh', function () {
    $k = rewardUji();
    $id = ajukanRewardUji($k, [$k['a']->id => 100_000, $k['b']->id => 50_000])->data['id'];
    jalankan(SetujuiReward::class, $k['mudir'], ['id' => $id, 'setujui' => true]);

    DB::beginTransaction();
    SaldoPegawai::mutasi($k['b']->id, '2026-12-10', 'belanja', -1, 'penjualan', 0, null);
    expect(fn () => batalkanUji('reward_pegawai', $id, $k['bendahara']))->toThrow(ValidationException::class);
    DB::rollBack();

    expect(batalkanUji('reward_pegawai', $id, $k['bendahara'])->isOk())->toBeTrue()
        ->and(RewardPegawai::query()->findOrFail($id)->status)->toBe(StatusDokumen::Batal)
        ->and(SaldoPegawai::saldo($k['a']->id))->toBe(0)->and(SaldoAkun::saldo(akunUji('2108')))->toBe(0)->and(SaldoAkun::saldo(akunUji('5107')))->toBe(0)
        ->and(fn () => SaldoPegawai::mutasi($k['a']->id, '2026-12-10', 'belanja', -1, 'penjualan', 0, null))->toThrow(ValidationException::class);
});

it('memakai insentif SHU sampai pagunya dan mengunci pembatalan SHU', function () {
    $k = rewardUji();
    jalankan(CatatPenjualan::class, $k['kasir'], ['outlet_id' => $k['toko'], 'metode' => 'tunai', 'item' => [['produk_id' => $k['roti'], 'qty' => 10]]]); // SHU 20.000, insentif 4.000
    hariUji('2027-01-05 08:00:00');
    app(TutupBuku::class)->laksanakan(2026, 12, null);
    $shu = jalankan(SusunShu::class, $k['bendahara'], ['unit_id' => $k['unit']->id, 'tahun' => 2026, 'alokasi' => AlokasiShu::bawaan()])->data['id'];
    $dariShu = fn (int $jumlah) => ajukanRewardUji($k, [$k['a']->id => $jumlah], ['sumber' => 'shu', 'koperasi_shu_id' => $shu]);

    expect(fn () => $dariShu(1_000))->toThrow(ValidationException::class); // belum disahkan
    jalankan(SahkanShu::class, $k['mudir'], ['id' => $shu, 'setujui' => true]);

    $id = $dariShu(3_000)->data['id'];
    expect(fn () => $dariShu(1_001))->toThrow(ValidationException::class) // pengajuan menunggu ikut dihitung
        ->and(fn () => batalkanUji('koperasi_shu', $shu, $k['bendahara']))->toThrow(ValidationException::class);

    jalankan(SetujuiReward::class, $k['mudir'], ['id' => $id, 'setujui' => true]);
    expect(SaldoAkun::saldo(akunUji('3104')))->toBe(1_000)->and(SaldoAkun::saldo(akunUji('5107')))->toBe(3_000)->and(SaldoPegawai::saldo($k['a']->id))->toBe(3_000);

    batalkanUji('reward_pegawai', $id, $k['bendahara']);
    expect(SaldoAkun::saldo(akunUji('3104')))->toBe(4_000)->and(batalkanUji('koperasi_shu', $shu, $k['bendahara'])->isOk())->toBeTrue();
});

it('hanya pemilik akun yang memasang PIN, dan petugas hanya membuka kunci atau menghapus', function () {
    $k = rewardUji();
    $pin = ['pin_baru' => '246810', 'pin_baru_confirmation' => '246810'];
    $hasil = jalankan(AturPinPegawai::class, $k['a']->user, [...$pin, 'pegawai_id' => $k['b']->id]);

    expect($hasil->isOk())->toBeTrue()->and(json_encode($hasil->data))->not->toContain('246810')
        ->and(PegawaiBelanja::query()->sole()->pegawai_id)->toBe($k['a']->id)
        ->and(json_encode(PegawaiBelanja::query()->sole()))->not->toContain('pin_hash')
        ->and(fn () => jalankan(AturPinPegawai::class, $k['kasir'], $pin))->toThrow(AuthorizationException::class) // bukan pegawai
        ->and(fn () => jalankan(AturPinPegawai::class, $k['a']->user, [...$pin, 'pin_baru' => '12ab56']))->toThrow(ValidationException::class)
        ->and(fn () => jalankan(ResetPinPegawai::class, $k['kasir'], ['pegawai_id' => $k['a']->id, 'tindakan' => 'hapus']))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(ResetPinPegawai::class, $k['bendahara'], ['pegawai_id' => $k['a']->id, 'tindakan' => 'ganti']))->toThrow(ValidationException::class)
        ->and(jalankan(ResetPinPegawai::class, $k['bendahara'], ['pegawai_id' => $k['a']->id, 'tindakan' => 'hapus'])->isOk())->toBeTrue()
        ->and(PegawaiBelanja::query()->sole()->pin_hash)->toBeNull();
});

it('diajukan dan disetujui dari layar, lalu terlihat di Saldo Saya dan rekap Excel', function () {
    $k = rewardUji();
    masukSebagai($k['bendahara']);
    Livewire::test(ManageRewardPegawai::class)
        ->callAction(TestAction::make('ajukan')->table(), ['unit_id' => $k['unit']->id, 'sumber' => 'kinerja', 'alasan' => 'Pembimbing lomba', 'item' => [['pegawai_id' => $k['a']->id, 'jumlah' => 75_000]]])
        ->assertHasNoFormErrors();
    $r = RewardPegawai::query()->sole();
    Livewire::test(ManageRewardPegawai::class)->assertCanSeeTableRecords([$r])->assertActionHidden(TestAction::make('setujui')->table($r));

    masukSebagai($k['mudir']);
    Livewire::test(ManageRewardPegawai::class)->callAction(TestAction::make('setujui')->table($r))->assertHasNoFormErrors();
    $berkas = $this->get(route('filament.admin.koperasi.ekspor', ['jenis' => 'reward', 'dari' => '2026-01-01', 'sampai' => '2026-12-31']))->assertOk()->baseResponse->getFile()->getPathname();
    $x = new Reader;
    $x->open($berkas);
    $baris = [];
    foreach ($x->getSheetIterator() as $lembar) {
        foreach ($lembar->getRowIterator() as $b) {
            $baris[] = $b->toArray();
        }
    }
    $x->close();
    expect($baris)->toHaveCount(2)->and([$baris[1][0], ...array_slice($baris[1], 2)])->toBe(['Ustadz Ahmad', 2026, 75_000, 0, 75_000, 75_000]);

    masukSebagai($k['a']->user);
    Livewire::test(SaldoSaya::class)->assertSee('Rp75.000')->assertSee('Pembimbing lomba')->assertSee('Belum ada PIN')
        ->callAction('pin', ['pin_baru' => '135790', 'pin_baru_confirmation' => '135790'])->assertHasNoFormErrors()->assertSee('PIN belanja aktif');
    $this->get('/admin/sdm/reward-pegawai')->assertForbidden();
    masukSebagai($k['b']->user);
    Livewire::test(SaldoSaya::class)->assertDontSee('Rp75.000')->assertSee('Belum ada riwayat');
    masukSebagai($k['kasir']);
    $this->get('/admin/saldo-saya')->assertForbidden();
});
