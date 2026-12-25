<?php

use App\Accounting\JurnalPoster;
use App\Accounting\PostingRules\Sederhana;
use App\Accounting\TutupBuku;
use App\Actions\Koperasi\CatatPenjualan;
use App\Actions\Koperasi\SahkanShu;
use App\Actions\Koperasi\SusunShu;
use App\Agent\Risk;
use App\Enums\StatusKoperasi;
use App\Enums\SumberJurnal;
use App\Filament\Resources\ShuKoperasi\Pages\ManageShuKoperasi;
use App\Models\AuditLog;
use App\Models\DokumenVerifikasi;
use App\Models\Jurnal;
use App\Models\KoperasiShu;
use App\Models\PeriodeAkuntansi;
use App\Models\Unit;
use App\Queries\Keuangan\FilterLaporan;
use App\Queries\Keuangan\LaporanKeuangan;
use App\Queries\Keuangan\SaldoAkun;
use App\Support\Koperasi\AlokasiShu;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Tahap 12F-2 M1: SHU koperasi per unit per tahun (D-213, D-214). */

/** @return array<string, mixed> tokoUji dengan SHU 2025 = 50.000 − 30.000 − 1.500 (kas shift) − 3.497 (beban) = 15.003; $tutup: Desember 2025 ditutup */
function shuUji(bool $tutup = true): array
{
    hariUji('2025-12-10 08:00:00');
    $k = tokoUji();
    jalankan(CatatPenjualan::class, $k['kasir'], ['outlet_id' => $k['toko'], 'metode' => 'tunai', 'item' => [['produk_id' => $k['roti'], 'qty' => 10]]]);
    $kas = akunUji('1111')->id;
    $posting = fn (string $akun, int $jumlah, string $sumber, ?int $unit) => app(JurnalPoster::class)->posting(Sederhana::jurnal(SumberJurnal::Koperasi, '2025-12-10', $unit, 'Uji', [[akunUji($akun)->id, $jumlah]], [[$kas, $jumlah]], $sumber, 1));
    $posting('5206', 1_500, 'koperasi_shift', $k['unit']->id);
    $posting('5206', 9_000, 'opname_kas', $k['unit']->id); // selisih kas bendahara: bukan urusan koperasi
    $posting('5210', 3_497, 'kas_transaksi', $k['unit']->id);
    $posting('5210', 7_777, 'kas_transaksi', unit('SMP', 'smp')->id); // unit lain

    hariUji('2026-01-05 08:00:00');

    if ($tutup) {
        app(TutupBuku::class)->laksanakan(2025, 12, null);
    }

    return $k;
}

/** @param  array<string, mixed>  $ubah */
function susunShuUji(array $k, array $ubah = []): mixed
{
    return jalankan(SusunShu::class, $k['bendahara'], ['unit_id' => $k['unit']->id, 'tahun' => 2025, 'alokasi' => AlokasiShu::bawaan(), ...$ubah]);
}

it('membagi SHU tepat 100% dan mencatat sisa pembulatan', function () {
    expect(AlokasiShu::hitung(15_003, AlokasiShu::bawaan()))->toBe(['pos' => [
        'cadangan' => ['bp' => 4_000, 'nominal' => 6_001], 'pengembangan' => ['bp' => 3_000, 'nominal' => 4_500], 'insentif' => ['bp' => 2_000, 'nominal' => 3_000], 'sosial' => ['bp' => 1_000, 'nominal' => 1_500],
    ], 'sisa' => 2])
        ->and(AlokasiShu::persen(3_333))->toBe('33,33%')->and(AlokasiShu::persen(4_000))->toBe('40%')
        ->and(fn () => AlokasiShu::hitung(100, [...AlokasiShu::bawaan(), 'sosial' => 999]))->toThrow(InvalidArgumentException::class);

    foreach ([1, 7, 99, 100_001, 987_654_321] as $shu) {
        $h = AlokasiShu::hitung($shu, ['cadangan' => 3_333, 'pengembangan' => 3_333, 'insentif' => 3_333, 'sosial' => 1]);
        expect(array_sum(array_column($h['pos'], 'nominal')) + $h['sisa'])->toBe($shu)->and($h['sisa'])->toBeLessThan(4);
    }
});

it('hanya menghitung tahun yang sudah ditutup, dari akun koperasi unit itu', function () {
    $k = shuUji(tutup: false);
    expect(susunShuUji($k)->message)->toContain('belum ditutup');

    app(TutupBuku::class)->laksanakan(2025, 12, null);
    PeriodeAkuntansi::query()->create(['tahun' => 2025, 'bulan' => 6, 'status' => PeriodeAkuntansi::TERBUKA]);
    expect(susunShuUji($k)->message)->toContain('masih terbuka');
    PeriodeAkuntansi::query()->where('bulan', 6)->delete();

    expect(fn () => susunShuUji($k, ['alokasi' => [...AlokasiShu::bawaan(), 'sosial' => 500]]))->toThrow(ValidationException::class)
        ->and(fn () => susunShuUji($k, ['alokasi' => ['cadangan' => 10_000]]))->toThrow(ValidationException::class)
        ->and(fn () => jalankan(SusunShu::class, $k['kasir'], ['unit_id' => $k['unit']->id, 'tahun' => 2025, 'alokasi' => AlokasiShu::bawaan()]))->toThrow(AuthorizationException::class);

    $hasil = susunShuUji($k);
    expect($hasil->data['total'])->toBe(15_003)->and($hasil->data['sisa_pembulatan'])->toBe(2)
        ->and(KoperasiShu::query()->sole()->komponen)->toMatchArray(['pendapatan' => 50_000, 'hpp' => 30_000, 'selisih_persediaan' => 0, 'selisih_kas' => 1_500, 'beban_operasional' => 3_497, 'hasil' => 15_003])
        ->and(Jurnal::query()->where('sumber_type', 'koperasi_shu')->exists())->toBeFalse()
        ->and(susunShuUji($k)->isOk())->toBeFalse()
        ->and(susunShuUji($k, ['unit_id' => Unit::query()->where('kode', 'SMP')->sole()->id])->message)->toContain('Tidak ada SHU');
});

it('disahkan orang lain sekali, tanpa mengubah total aset neto', function () {
    $k = shuUji();
    $id = susunShuUji($k)->data['id'];
    $mudir = pengguna('mudir');
    $neto = fn (): array => LaporanKeuangan::untuk(FilterLaporan::dari(['dari' => '2026-01-01', 'sampai' => '2026-01-31']))->posisiKeuangan();
    $awal = $neto()['aset_neto'];

    // Penyusun dengan izin sahkan tetap ditolak; agent tidak bisa sama sekali.
    $k['bendahara']->givePermissionTo('koperasi.shu_sahkan');
    expect(jalankan(SahkanShu::class, $k['bendahara']->fresh(), ['id' => $id, 'setujui' => true])->message)->toContain('orang lain')
        ->and(jalankan(SahkanShu::class, agentActor(Risk::R2), ['id' => $id, 'setujui' => true])->isOk())->toBeFalse();

    // Dikembalikan, disusun ulang di nomor yang sama, lalu disahkan.
    expect(jalankan(SahkanShu::class, $mudir, ['id' => $id, 'setujui' => false, 'catatan' => 'Naikkan insentif'])->isOk())->toBeTrue()
        ->and(susunShuUji($k, ['alokasi' => ['cadangan' => 3_000, 'pengembangan' => 3_000, 'insentif' => 3_000, 'sosial' => 1_000]])->data['id'])->toBe($id)
        ->and(jalankan(SahkanShu::class, $mudir, ['id' => $id, 'setujui' => true])->isOk())->toBeTrue()
        ->and(jalankan(SahkanShu::class, $mudir, ['id' => $id, 'setujui' => true])->isOk())->toBeFalse();

    $shu = KoperasiShu::query()->sole();
    expect($shu->status)->toBe(StatusKoperasi::Disahkan)->and($shu->nomor)->toBe('SHU-2025-0001')
        ->and(Jurnal::query()->where('sumber_type', 'koperasi_shu')->sole()->tanggal->toDateString())->toBe('2026-01-05')
        ->and(SaldoAkun::saldo(akunUji('3102')))->toBe(4_503)->and(SaldoAkun::saldo(akunUji('3103')))->toBe(4_500)
        ->and(SaldoAkun::saldo(akunUji('3104')))->toBe(4_500)->and(SaldoAkun::saldo(akunUji('3105')))->toBe(1_500)
        ->and($neto()['aset_neto'])->toBe($awal)->and($neto()['seimbang'])->toBeTrue()
        ->and($shu->data)->toMatchArray(['total' => 15_003, 'sisa_pembulatan' => 3, 'pengesah' => $mudir->name, 'penyusun' => $k['bendahara']->name])
        ->and(AuditLog::query()->where('action', 'koperasi.sahkan_shu')->count())->toBeGreaterThanOrEqual(2);
});

it('dibatalkan dengan jurnal balik, QR dicabut, dan tahunnya bisa disusun ulang', function () {
    $k = shuUji();
    $id = susunShuUji($k)->data['id'];
    jalankan(SahkanShu::class, pengguna('mudir'), ['id' => $id, 'setujui' => true]);

    masukSebagai($k['bendahara']);
    $isi = $this->get("/admin/koperasi/dokumen/shu/{$id}")->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
    $dok = DokumenVerifikasi::query()->withoutGlobalScopes()->sole();
    expect(halamanPdf((string) $isi))->toBe(1)->and($dok->kode)->toStartWith('SHU.')->and(array_keys($dok->metadata_publik_json))->toEqualCanonicalizing(['lembaga', 'cakupan']);
    $this->get('/verifikasi/dokumen/'.$dok->kode)->assertOk()->assertSee('SAH')->assertSee('SHU Koperasi Tahun 2025')->assertDontSeeText('Rp')->assertDontSee('15.003');
    masukSebagai($k['kasir']);
    $this->get("/admin/koperasi/dokumen/shu/{$id}")->assertForbidden();

    expect(batalkanUji('koperasi_shu', $id, $k['bendahara'])->isOk())->toBeTrue()
        ->and(KoperasiShu::query()->findOrFail($id))->status->toBe(StatusKoperasi::Batal)->kunci->toBeNull()
        ->and(SaldoAkun::saldo(akunUji('3102')))->toBe(0)->and(SaldoAkun::saldo(akunUji('3104')))->toBe(0);
    $this->get('/verifikasi/dokumen/'.$dok->kode)->assertSee('DICABUT');
    expect(susunShuUji($k)->data['nomor'])->toBe('SHU-2025-0002');
});

it('disusun dan disahkan dari layar dengan persen', function () {
    $k = shuUji();
    masukSebagai($k['bendahara']);
    Livewire::test(ManageShuKoperasi::class)
        ->callAction(TestAction::make('susun')->table(), ['unit_id' => $k['unit']->id, 'tahun' => 2025, 'persen' => ['cadangan' => 33.33, 'pengembangan' => 33.33, 'insentif' => 33.33, 'sosial' => 0.01]])
        ->assertHasNoFormErrors()->assertSee('SHU-2025-0001');
    $shu = KoperasiShu::query()->sole();
    expect($shu->alokasi['cadangan']['bp'])->toBe(3_333)->and($shu->alokasi['sosial']['bp'])->toBe(1);
    Livewire::test(ManageShuKoperasi::class)->assertActionHidden(TestAction::make('sahkan')->table($shu));

    masukSebagai(pengguna('mudir'));
    Livewire::test(ManageShuKoperasi::class)->callAction(TestAction::make('sahkan')->table($shu))->assertHasNoFormErrors();
    expect($shu->fresh()?->status)->toBe(StatusKoperasi::Disahkan);

    masukSebagai($k['kasir']);
    $this->get('/admin/keuangan/koperasi-shu')->assertForbidden();
});
