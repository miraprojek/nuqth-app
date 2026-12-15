<?php

use App\Actions\Kepegawaian\AjukanCuti;
use App\Actions\Kepegawaian\AturGajiPegawai;
use App\Actions\Kepegawaian\HitungGaji;
use App\Actions\Kepegawaian\PostingGaji;
use App\Actions\Kepegawaian\SimpanCutiJenis;
use App\Actions\Kepegawaian\SimpanGajiKomponen;
use App\Actions\Keuangan\CairkanPinjaman;
use App\Actions\Keuangan\CatatAsetTetap;
use App\Actions\Keuangan\CatatDonasi;
use App\Actions\Keuangan\CatatRealisasiBos;
use App\Actions\Keuangan\CatatUtang;
use App\Actions\Keuangan\MutasiTabunganSantri;
use App\Actions\Keuangan\SahkanAnggaran;
use App\Actions\Keuangan\SimpanAnggaran;
use App\Actions\Keuangan\SimpanKampanyeDonasi;
use App\Actions\Keuangan\TerbitkanTagihanMassal;
use App\Actions\Keuangan\TerimaPembayaran;
use App\Actions\Koperasi\AjukanTopup;
use App\Actions\Koperasi\BeliStok;
use App\Actions\Koperasi\CatatPenjualan;
use App\Actions\Koperasi\SimpanOutlet;
use App\Actions\Koperasi\SimpanProduk;
use App\Actions\Koperasi\VerifikasiTopup;
use App\Filament\Resources\Anggaran\Pages\ManageAnggaran;
use App\Filament\Resources\AsetTetap\Pages\ManageAsetTetap;
use App\Filament\Resources\BosRealisasi\Pages\ManageBosRealisasi;
use App\Filament\Resources\BuktiPotong\Pages\ManageBuktiPotong;
use App\Filament\Resources\CutiPengajuan\Pages\ManageCutiPengajuan;
use App\Filament\Resources\Donasi\Pages\ManageDonasi;
use App\Filament\Resources\GajiKomponen\Pages\ManageGajiKomponen;
use App\Filament\Resources\GajiPeriode\Pages\ManageGajiPeriode;
use App\Filament\Resources\PinjamanPegawai\Pages\ManagePinjamanPegawai;
use App\Filament\Resources\Produk\Pages\ManageProduk;
use App\Filament\Resources\TitipanMutasi\Pages\ManageTitipanMutasi;
use App\Filament\Resources\TopupRequest\Pages\ManageTopupRequest;
use App\Filament\Resources\Utang\Pages\ManageUtang;
use App\Models\Anggaran;
use App\Models\AnggaranBaris;
use App\Models\GajiPeriode;
use App\Models\PinjamanPegawai;
use App\Models\Produk;
use App\Models\Utang;
use App\Models\Vendor;
use App\Queries\Keuangan\BukuKas;
use App\Support\FeatureFlags;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

/** Satu set data Fase 7 yang mengisi setiap layar baru, agar kolom & aksi per baris ikut dirender. */
function dataKeuanganLanjutanUi(): array
{
    hariUji('2026-12-14 09:00:00');
    coaUji();
    app(FeatureFlags::class)->set('bos', true);
    $k = kelasAbsen(1, unit('TMI', 'tmi'));
    $unit = $k['unit'];
    $ustadz = $k['ustadz'];
    $santri = $k['santri'][0];
    $bendahara = pengguna('bendahara', [$unit]);
    $mudir = pengguna('mudir', [$unit]);
    $kas = akunUji('1111')->id;

    // Penggajian + PPh 21 → bukti potong; pinjaman; cuti.
    $gapok = jalankan(SimpanGajiKomponen::class, $bendahara, ['kode' => 'GAPOK', 'nama' => 'Gaji pokok', 'jenis' => 'pendapatan', 'hitung' => 'tetap'])->data['id'];
    $pph = jalankan(SimpanGajiKomponen::class, $bendahara, ['kode' => 'PPH21', 'nama' => 'PPh 21', 'jenis' => 'potongan', 'hitung' => 'persen'])->data['id'];
    jalankan(AturGajiPegawai::class, $bendahara, ['pegawai_id' => $ustadz->id, 'komponen' => [['gaji_komponen_id' => $gapok, 'nominal' => 1_000_000], ['gaji_komponen_id' => $pph, 'nominal' => 500]]]);
    $gaji = jalankan(HitungGaji::class, $bendahara, ['tahun' => 2026, 'bulan' => 11, 'unit_id' => $unit->id])->data['id'];
    jalankan(PostingGaji::class, $bendahara, ['id' => $gaji]);
    jalankan(CairkanPinjaman::class, $bendahara, ['pegawai_id' => $ustadz->id, 'jumlah' => 600_000, 'tenor_bulan' => 3, 'akun_kas_id' => $kas]);
    $cuti = jalankan(SimpanCutiJenis::class, admin(), ['kode' => 'TAHUNAN', 'nama' => 'Cuti tahunan', 'kuota_tahunan' => 12])->data['id'];
    jalankan(AjukanCuti::class, admin(), ['pegawai_id' => $ustadz->id, 'cuti_jenis_id' => $cuti, 'mulai' => '2026-12-21', 'selesai' => '2026-12-22', 'alasan' => 'Acara keluarga']);

    // Utang (PPh 23) & aset tetap.
    $vendor = Vendor::query()->create(['kode' => 'V01', 'nama' => 'CV Servis', 'is_aktif' => true]);
    jalankan(CatatUtang::class, $bendahara, ['vendor_id' => $vendor->id, 'tanggal' => '2026-12-05', 'jatuh_tempo' => '2027-01-05',
        'keterangan' => 'Servis AC asrama', 'akun_debit_id' => akunUji('5203')->id, 'jumlah' => 1_000_000, 'kena_pph23' => true]);
    jalankan(CatatAsetTetap::class, $bendahara, ['nama' => 'Laptop TU', 'kategori' => 'peralatan', 'tanggal_perolehan' => '2026-10-15',
        'harga_perolehan' => 4_800_000, 'cara_perolehan' => 'kas', 'akun_kas_id' => $kas]);

    // Anggaran RAPBS + RKAS BOS (disahkan) dan realisasinya.
    $rkas = jalankan(SimpanAnggaran::class, $bendahara, ['tahun' => 2026, 'jenis' => 'rkas_bos', 'nama' => 'RKAS BOS 2026', 'unit_id' => $unit->id, 'pagu_pendapatan' => 100_000_000,
        'baris' => [['akun_id' => akunUji('5101')->id, 'uraian' => 'Honor GTT', 'komponen_bos' => 'honor', 'jumlah' => 30_000_000]]])->data['id'];
    jalankan(SahkanAnggaran::class, $mudir, ['id' => $rkas]);
    jalankan(SimpanAnggaran::class, $bendahara, ['tahun' => 2026, 'jenis' => 'rapbs', 'nama' => 'RAPBS 2026', 'unit_id' => $unit->id,
        'baris' => [['akun_id' => akunUji('5203')->id, 'uraian' => 'Pemeliharaan', 'jumlah' => 10_000_000]]]);
    jalankan(CatatRealisasiBos::class, $bendahara, ['anggaran_baris_id' => AnggaranBaris::query()->where('anggaran_id', $rkas)->value('id'),
        'uraian' => 'Honor GTT November', 'jumlah' => 2_000_000, 'akun_kas_id' => akunUji('1112')->id]);

    // Tabungan, donasi, titipan lebih bayar.
    jalankan(MutasiTabunganSantri::class, $bendahara, ['santri_id' => $santri->id, 'jenis' => 'setor', 'jumlah' => 100_000]);
    $kampanye = jalankan(SimpanKampanyeDonasi::class, $bendahara, ['kode' => 'MASJID', 'nama' => 'Renovasi Masjid', 'target' => 50_000_000, 'dana' => 'dengan_pembatasan', 'mulai' => '2026-12-01'])->data['id'];
    jalankan(CatatDonasi::class, $bendahara, ['nama_donatur' => 'H. Ahmad', 'jumlah' => 5_000_000, 'kampanye_donasi_id' => $kampanye]);
    jalankan(CatatDonasi::class, $bendahara, ['nama_donatur' => 'Fulan', 'anonim' => true, 'jumlah' => 250_000]);
    jalankan(TerbitkanTagihanMassal::class, $bendahara, ['unit_id' => $unit->id, 'tagihan_jenis_id' => jenisTagihanUji()->id, 'periode' => '2026-12']);
    jalankan(TerimaPembayaran::class, $bendahara, ['santri_id' => $santri->id, 'jumlah' => 700_000, 'metode' => 'tunai', 'lebih_jadi_titipan' => true]);

    // Koperasi: outlet, produk, stok, top-up, penjualan.
    $toko = jalankan(SimpanOutlet::class, $bendahara, ['kode' => 'KOP', 'nama' => 'Koperasi Putra', 'tipe' => 'barang', 'unit_id' => $unit->id, 'akun_kas_id' => $kas])->data['id'];
    $roti = jalankan(SimpanProduk::class, $bendahara, ['outlet_id' => $toko, 'kode' => 'RT01', 'nama' => 'Roti cokelat', 'harga_jual' => 5_000])->data['id'];
    jalankan(BeliStok::class, $bendahara, ['produk_id' => $roti, 'qty' => 10, 'harga_satuan' => 3_000]);
    $t = jalankan(AjukanTopup::class, $bendahara, ['santri_id' => $santri->id, 'jumlah' => 60_000, 'metode' => 'tunai']);
    jalankan(VerifikasiTopup::class, $bendahara, ['id' => $t->data['id'], 'setujui' => true]);
    jalankan(AjukanTopup::class, $bendahara, ['santri_id' => $santri->id, 'jumlah' => 40_000, 'metode' => 'transfer', 'tanggal_transfer' => '2026-12-13']);
    jalankan(CatatPenjualan::class, pengguna('kasir_koperasi', [$unit]), ['outlet_id' => $toko, 'metode' => 'tunai', 'uang_diterima' => 20_000, 'item' => [['produk_id' => $roti, 'qty' => 3]]]);

    expect(jurnalSemuaSeimbang())->toBeTrue();

    return ['unit' => $unit, 'bendahara' => $bendahara, 'mudir' => $mudir];
}

dataset('halaman_keuangan_lanjutan', [
    'penggajian' => ['/admin/sdm/penggajian', 'GJ-'],
    'komponen gaji' => ['/admin/sdm/komponen-gaji', 'Gaji pokok'],
    'cuti' => ['/admin/sdm/cuti', 'Cuti tahunan'],
    'pinjaman' => ['/admin/sdm/pinjaman', 'Rp600.000'],
    'utang' => ['/admin/keuangan/utang', 'CV Servis'],
    'aset tetap' => ['/admin/keuangan/aset-tetap', 'Laptop TU'],
    'anggaran' => ['/admin/keuangan/anggaran', 'RKAS BOS 2026'],
    'dana bos' => ['/admin/keuangan/dana-bos', 'Honor GTT November'],
    'pajak' => ['/admin/keuangan/pajak', 'PPh 23'],
    'tabungan' => ['/admin/keuangan/tabungan', 'Rp100.000'],
    'donasi' => ['/admin/keuangan/donasi', 'Hamba Allah'],
    'titipan' => ['/admin/keuangan/titipan', '+ Masuk'],
    'pembayaran daring' => ['/admin/keuangan/pembayaran-daring', 'Pembayaran Daring'],
    'produk koperasi' => ['/admin/keuangan/koperasi-produk', 'Roti cokelat'],
    'top-up' => ['/admin/keuangan/topup', 'Rp40.000'],
    'transaksi koperasi' => ['/admin/keuangan/koperasi-transaksi', 'Koperasi Putra'],
    'kasir' => ['/admin/keuangan/kasir', 'Koperasi Putra'],
    'buku kas' => ['/admin/keuangan/buku-kas', 'Saldo akhir'],
]);

it('membuka setiap layar keuangan lanjutan dengan data terisi', function (string $url, string $teks) {
    dataKeuanganLanjutanUi();
    masukSebagai(admin());

    $this->get($url)->assertOk()->assertSee($teks, false);
})->with('halaman_keuangan_lanjutan');

it('membuka setiap modal aksi Fase 7 tanpa galat formulir', function () {
    dataKeuanganLanjutanUi();
    masukSebagai(admin());

    $kepala = [
        ManageGajiPeriode::class => ['hitung'], ManageGajiKomponen::class => ['tarif', 'atur', 'baru'], ManageCutiPengajuan::class => ['jenis', 'ajukan'],
        ManagePinjamanPegawai::class => ['cairkan'], ManageUtang::class => ['catat'], ManageAsetTetap::class => ['catat', 'susutkan'],
        ManageAnggaran::class => ['susun'], ManageBosRealisasi::class => ['catat'], ManageBuktiPotong::class => ['setor'],
        ManageDonasi::class => ['kampanye', 'catat'], ManageTitipanMutasi::class => ['pakai', 'kembalikan'],
        ManageProduk::class => ['outlet', 'produk'], ManageTopupRequest::class => ['batas', 'loket'],
    ];

    foreach ($kepala as $halaman => $aksi) {
        $lw = Livewire::test($halaman)->assertOk();

        foreach ($aksi as $nama) {
            $lw->mountAction(TestAction::make($nama)->table())->assertHasNoErrors()->assertActionMounted(TestAction::make($nama)->table());
            $lw->call('unmountAction');
        }
    }

    // Aksi per baris yang membuka formulir/isi modal.
    $periode = GajiPeriode::query()->firstOrFail();
    $rkas = Anggaran::query()->where('jenis', 'rkas_bos')->firstOrFail();
    $baris = [
        [ManageGajiPeriode::class, 'slip', $periode], [ManageUtang::class, 'bayar', Utang::query()->firstOrFail()],
        [ManagePinjamanPegawai::class, 'angsur', PinjamanPegawai::query()->firstOrFail()], [ManageAnggaran::class, 'realisasi', $rkas],
        [ManageAnggaran::class, 'ubah', Anggaran::query()->where('jenis', 'rapbs')->firstOrFail()], [ManageProduk::class, 'opname', Produk::query()->firstOrFail()],
    ];

    foreach ($baris as [$halaman, $nama, $record]) {
        Livewire::test($halaman)->mountAction(TestAction::make($nama)->table($record))->assertHasNoErrors()->assertActionMounted(TestAction::make($nama)->table($record));
    }

    // Isi modal (slip & realisasi) dirender langsung dari view-nya.
    $slip = view('filament.keuangan.slip-daftar', ['slip' => $periode->slip()->with('pegawai.user')->get(), 'bisaUnduh' => true])->render();
    expect($slip)->toContain('Rp1.000.000')->toContain('Rp950.000')->toContain('PDF');

    $realisasi = view('filament.keuangan.realisasi-anggaran', ['baris' => BukuKas::realisasiAnggaran($rkas)])->render();
    expect($realisasi)->toContain('Honor GTT')->toContain('Rp30.000.000')->toContain('Rp2.000.000')->toContain('Rp28.000.000');
});

it('menyembunyikan layar Dana BOS & koperasi saat modulnya mati, dan membatasi layar per peran', function () {
    $d = dataKeuanganLanjutanUi();

    masukSebagai($d['bendahara']);
    foreach (['/admin/sdm/penggajian', '/admin/keuangan/utang', '/admin/keuangan/anggaran', '/admin/keuangan/tabungan', '/admin/keuangan/donasi', '/admin/keuangan/buku-kas'] as $url) {
        expect($this->get($url)->status())->toBe(200, $url);
    }

    app(FeatureFlags::class)->set('bos', false);
    app(FeatureFlags::class)->set('koperasi', false);
    foreach (['/admin/keuangan/dana-bos', '/admin/keuangan/koperasi-produk', '/admin/keuangan/topup', '/admin/keuangan/koperasi-transaksi', '/admin/keuangan/kasir'] as $url) {
        expect($this->get($url)->status())->toBe(403, $url);
    }

    masukSebagai(pengguna('santri', [$d['unit']]));
    foreach (['/admin/sdm/penggajian', '/admin/keuangan/anggaran', '/admin/keuangan/pajak', '/admin/keuangan/buku-kas'] as $url) {
        expect($this->get($url)->status())->toBe(403, $url);
    }
});
