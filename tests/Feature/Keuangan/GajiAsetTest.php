<?php

use App\Actions\Kepegawaian\AjukanCuti;
use App\Actions\Kepegawaian\AturGajiPegawai;
use App\Actions\Kepegawaian\BayarGaji;
use App\Actions\Kepegawaian\HitungGaji;
use App\Actions\Kepegawaian\PostingGaji;
use App\Actions\Kepegawaian\PutuskanCuti;
use App\Actions\Kepegawaian\SimpanCutiJenis;
use App\Actions\Kepegawaian\SimpanGajiKomponen;
use App\Actions\Kepegawaian\SimpanHonorTarif;
use App\Actions\Keuangan\AjukanPembatalan;
use App\Actions\Keuangan\BayarUtang;
use App\Actions\Keuangan\CairkanPinjaman;
use App\Actions\Keuangan\CatatAsetTetap;
use App\Actions\Keuangan\CatatUtang;
use App\Actions\Keuangan\PutuskanPersetujuan;
use App\Actions\Keuangan\SusutkanAsetBulanan;
use App\Enums\StatusAbsenPegawai;
use App\Enums\StatusDokumen;
use App\Models\AbsensiPegawai;
use App\Models\AsetTetap;
use App\Models\BuktiPotong;
use App\Models\CutiJenis;
use App\Models\GajiPeriode;
use App\Models\GajiSlip;
use App\Models\Penyusutan;
use App\Models\PinjamanPegawai;
use App\Models\User;
use App\Models\Vendor;
use App\Queries\Keuangan\SaldoAkun;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fase 7: penggajian & honor (D-084), utang/pinjaman (D-085), aset & penyusutan otomatis (D-086), cuti.
 */
function siapkanGaji(): array
{
    $bendahara = pengguna('bendahara');
    $k = kelasAbsen(1, unit('TMI', 'tmi'));
    $ustadz = $k['ustadz'];

    // 5 sesi diajar pada November, 1 sesi Oktober (tidak dihitung).
    foreach (['2026-10-26', '2026-11-02', '2026-11-09', '2026-11-16', '2026-11-23', '2026-11-30'] as $tgl) {
        DB::table('jurnal_mengajar')->insert(['jadwal_id' => $k['jadwal']->id, 'kelas_id' => $k['kelas']->id, 'tanggal' => $tgl,
            'pegawai_id' => $ustadz->id, 'materi' => 'Nahwu', 'created_at' => now(), 'updated_at' => now()]);
    }

    foreach (['2026-11-02', '2026-11-03', '2026-11-04'] as $tgl) {
        AbsensiPegawai::query()->create(['pegawai_id' => $ustadz->id, 'unit_id' => $k['unit']->id, 'tanggal' => $tgl, 'status' => 'hadir', 'metode' => 'manual']);
    }

    jalankan(SimpanHonorTarif::class, $bendahara, ['tarif_per_jam' => 20_000, 'berlaku_mulai' => '2026-01-01']);
    jalankan(SimpanHonorTarif::class, $bendahara, ['tarif_per_jam' => 30_000, 'berlaku_mulai' => '2026-07-01', 'status_kepegawaian' => 'tetap']);
    jalankan(SimpanHonorTarif::class, $bendahara, ['tarif_per_jam' => 35_000, 'berlaku_mulai' => '2026-12-01', 'pegawai_id' => $ustadz->id]); // belum berlaku

    $gapok = jalankan(SimpanGajiKomponen::class, $bendahara, ['kode' => 'GAPOK', 'nama' => 'Gaji pokok', 'jenis' => 'pendapatan', 'hitung' => 'tetap'])->data['id'];
    $transport = jalankan(SimpanGajiKomponen::class, $bendahara, ['kode' => 'TRANSPORT', 'nama' => 'Uang transport', 'jenis' => 'pendapatan', 'hitung' => 'per_hadir'])->data['id'];
    $pph = jalankan(SimpanGajiKomponen::class, $bendahara, ['kode' => 'PPH21', 'nama' => 'PPh 21', 'jenis' => 'potongan', 'hitung' => 'persen'])->data['id'];

    jalankan(AturGajiPegawai::class, $bendahara, ['pegawai_id' => $ustadz->id, 'komponen' => [
        ['gaji_komponen_id' => $gapok, 'nominal' => 1_000_000],
        ['gaji_komponen_id' => $transport, 'nominal' => 10_000],
        ['gaji_komponen_id' => $pph, 'nominal' => 500], // 5%
    ]]);

    return [$bendahara, $ustadz, $k['unit']];
}

it('menghitung honor dari jurnal mengajar, memotong cicilan pinjaman & PPh 21, lalu menjurnal & membayar gaji', function () {
    hariUji('2026-12-01 08:00:00');
    coaUji();
    [$bendahara, $ustadz, $unit] = siapkanGaji();

    hariUji('2026-10-20 08:00:00');
    jalankan(CairkanPinjaman::class, $bendahara, ['pegawai_id' => $ustadz->id, 'jumlah' => 600_000, 'tenor_bulan' => 3]);
    hariUji('2026-12-01 08:00:00');

    $hasil = jalankan(HitungGaji::class, $bendahara, ['tahun' => 2026, 'bulan' => 11, 'unit_id' => $unit->id]);
    $slip = GajiSlip::query()->with('item')->where('gaji_periode_id', $hasil->data['id'])->sole();

    expect($slip->jam_mengajar)->toBe(5)->and($slip->tarif_per_jam)->toBe(30_000)->and($slip->hari_hadir)->toBe(3)
        ->and($slip->item->firstWhere('kode', 'HONOR')->jumlah)->toBe(150_000)
        ->and($slip->bruto)->toBe(1_180_000)
        ->and($slip->item->firstWhere('kode', 'PPH21')->jumlah)->toBe(59_000)
        ->and($slip->item->firstWhere('kode', 'PINJAMAN')->jumlah)->toBe(200_000)
        ->and($slip->neto)->toBe(921_000);

    // Hitung ulang draf tidak menggandakan slip.
    jalankan(HitungGaji::class, $bendahara, ['tahun' => 2026, 'bulan' => 11, 'unit_id' => $unit->id]);
    expect(GajiSlip::query()->count())->toBe(1);
    $slip = GajiSlip::query()->sole();

    jalankan(PostingGaji::class, $bendahara, ['id' => $hasil->data['id']]);
    $periode = GajiPeriode::query()->withoutGlobalScopes()->findOrFail($hasil->data['id']);

    expect($periode->status)->toBe(StatusDokumen::Diposting)
        ->and(SaldoAkun::saldo(akunUji('5101')))->toBe(1_180_000)
        ->and(SaldoAkun::saldo(akunUji('2102')))->toBe(921_000)
        ->and(SaldoAkun::saldo(akunUji('2105')))->toBe(59_000)
        ->and(SaldoAkun::saldo(akunUji('1203')))->toBe(400_000)
        ->and(PinjamanPegawai::query()->withoutGlobalScopes()->sole()->terbayar)->toBe(200_000)
        ->and(BuktiPotong::query()->where('jenis', 'pph21')->sole()->pph)->toBe(59_000)
        ->and(jurnalSemuaSeimbang())->toBeTrue();

    // Slip gaji PDF (teraudit).
    masukSebagai($bendahara);
    $this->get(route('filament.admin.keuangan.slip-gaji', $slip->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');

    jalankan(BayarGaji::class, $bendahara, ['id' => $periode->id, 'akun_kas_id' => akunUji('1111')->id]);
    expect(SaldoAkun::saldo(akunUji('2102')))->toBe(0)
        ->and($periode->refresh()->status)->toBe(StatusDokumen::Dibayar)
        ->and(jurnalSemuaSeimbang())->toBeTrue();
});

it('menahan gaji di atas ambang sampai disetujui pejabat lain', function () {
    hariUji('2026-12-01 08:00:00');
    coaUji();
    [$bendahara, $ustadz, $unit] = siapkanGaji();
    app(Settings::class)->set('keuangan.ambang_transaksi_besar', 1_000_000);

    $id = jalankan(HitungGaji::class, $bendahara, ['tahun' => 2026, 'bulan' => 11, 'unit_id' => $unit->id])->data['id'];
    $hasil = jalankan(PostingGaji::class, $bendahara, ['id' => $id]);
    expect(GajiPeriode::query()->withoutGlobalScopes()->find($id)->status)->toBe(StatusDokumen::MenungguPersetujuan)
        ->and(SaldoAkun::saldo(akunUji('5101')))->toBe(0);

    jalankan(PutuskanPersetujuan::class, pengguna('mudir'), ['id' => $hasil->data['persetujuan_id'], 'keputusan' => 'setujui']);
    expect(GajiPeriode::query()->withoutGlobalScopes()->find($id)->status)->toBe(StatusDokumen::Diposting)
        ->and(SaldoAkun::saldo(akunUji('5101')))->toBe(1_180_000);
});

it('menyusutkan aset otomatis per bulan secara idempoten dan menolak pembatalan aset yang sudah disusutkan', function () {
    hariUji('2026-10-15 08:00:00');
    coaUji();
    $bendahara = pengguna('bendahara');
    $aset = jalankan(CatatAsetTetap::class, $bendahara, ['nama' => 'Laptop TU', 'kategori' => 'peralatan', 'tanggal_perolehan' => '2026-10-15',
        'harga_perolehan' => 4_800_000, 'cara_perolehan' => 'kas', 'akun_kas_id' => akunUji('1111')->id]);
    expect(AsetTetap::query()->withoutGlobalScopes()->find($aset->data['id'])->umur_bulan)->toBe(48);

    hariUji('2026-12-01 01:30:00');
    expect(jalankan(SusutkanAsetBulanan::class, $bendahara, ['tahun' => 2026, 'bulan' => 10])->data['aset'])->toBe(0); // bulan perolehan

    $this->artisan('keuangan:susutkan')->assertSuccessful(); // bawaan: bulan lalu (November)
    jalankan(SusutkanAsetBulanan::class, $bendahara, ['tahun' => 2026, 'bulan' => 11]); // ulang → tidak dobel

    expect(Penyusutan::query()->count())->toBe(1)
        ->and(Penyusutan::query()->sole()->jumlah)->toBe(100_000)
        ->and(AsetTetap::query()->withoutGlobalScopes()->find($aset->data['id'])->akumulasi)->toBe(100_000)
        ->and(SaldoAkun::saldo(akunUji('5207')))->toBe(100_000)
        ->and(jurnalSemuaSeimbang())->toBeTrue();

    expect(fn () => jalankan(AjukanPembatalan::class, $bendahara, ['subjek_type' => 'aset_tetap', 'subjek_id' => $aset->data['id'], 'alasan' => 'Salah catat aset tetap']))
        ->toThrow(ValidationException::class);
    expect(jalankan(SusutkanAsetBulanan::class, $bendahara, ['tahun' => 2026, 'bulan' => 12])->isOk())->toBeFalse(); // bulan belum berakhir
});

it('memotong PPh 23 saat membayar utang jasa dan membuat bukti potong', function () {
    hariUji('2026-11-05 08:00:00');
    coaUji();
    $bendahara = pengguna('bendahara');
    $vendor = Vendor::query()->create(['kode' => 'V01', 'nama' => 'CV Servis', 'is_aktif' => true]);

    $u = jalankan(CatatUtang::class, $bendahara, ['vendor_id' => $vendor->id, 'tanggal' => '2026-11-05', 'jatuh_tempo' => '2026-12-05',
        'keterangan' => 'Servis AC asrama', 'akun_debit_id' => akunUji('5203')->id, 'jumlah' => 1_000_000, 'kena_pph23' => true]);
    jalankan(BayarUtang::class, $bendahara, ['utang_id' => $u->data['id'], 'jumlah' => 1_000_000, 'akun_kas_id' => akunUji('1111')->id]);

    expect(SaldoAkun::saldo(akunUji('2101')))->toBe(0)
        ->and(SaldoAkun::saldo(akunUji('2105')))->toBe(20_000)
        ->and(SaldoAkun::saldo(akunUji('1111')))->toBe(-980_000)
        ->and(BuktiPotong::query()->where('jenis', 'pph23')->sole()->pph)->toBe(20_000)
        ->and(jurnalSemuaSeimbang())->toBeTrue();
});

it('mengajukan cuti dengan saldo, menegakkan pemisahan tugas, dan mencatat absensi cuti saat disetujui', function () {
    hariUji('2026-11-01 08:00:00');
    $unit = unit('TMI', 'tmi');
    $ustadz = ustadzUji($unit);
    $admin = admin();
    $jenis = jalankan(SimpanCutiJenis::class, $admin, ['kode' => 'TAHUNAN', 'nama' => 'Cuti tahunan', 'kuota_tahunan' => 3])->data['id'];
    $userUstadz = User::query()->findOrFail($ustadz->user_id);

    expect(fn () => jalankan(AjukanCuti::class, $userUstadz, ['cuti_jenis_id' => $jenis, 'mulai' => '2026-11-02', 'selesai' => '2026-11-07', 'alasan' => 'Acara keluarga']))
        ->toThrow(ValidationException::class); // 5 hari kerja > kuota 3

    $c = jalankan(AjukanCuti::class, $userUstadz, ['cuti_jenis_id' => $jenis, 'mulai' => '2026-11-02', 'selesai' => '2026-11-04', 'alasan' => 'Acara keluarga']);
    expect($c->data['hari'])->toBe(3);

    expect(jalankan(PutuskanCuti::class, $admin, ['id' => $c->data['id'], 'setujui' => true])->isOk())->toBeTrue();
    expect(AbsensiPegawai::query()->withoutGlobalScopes()->where('pegawai_id', $ustadz->id)->where('status', StatusAbsenPegawai::Cuti->value)->count())->toBe(3)
        ->and(AjukanCuti::sisa($ustadz->id, CutiJenis::query()->find($jenis), 2026))->toBe(0);
});
