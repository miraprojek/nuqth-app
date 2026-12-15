<?php

namespace Database\Seeders;

use App\Actions\Kepegawaian\AjukanCuti;
use App\Actions\Kepegawaian\AturGajiPegawai;
use App\Actions\Kepegawaian\HitungGaji;
use App\Actions\Kepegawaian\SimpanHonorTarif;
use App\Actions\Keuangan\CairkanPinjaman;
use App\Actions\Keuangan\CatatAsetTetap;
use App\Actions\Keuangan\CatatDonasi;
use App\Actions\Keuangan\CatatUtang;
use App\Actions\Keuangan\MutasiTabunganSantri;
use App\Actions\Keuangan\SahkanAnggaran;
use App\Actions\Keuangan\SimpanAnggaran;
use App\Actions\Keuangan\SimpanKampanyeDonasi;
use App\Actions\Koperasi\AjukanTopup;
use App\Actions\Koperasi\BeliStok;
use App\Actions\Koperasi\CatatPenjualan;
use App\Actions\Koperasi\SimpanOutlet;
use App\Actions\Koperasi\SimpanProduk;
use App\Actions\Koperasi\VerifikasiTopup;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Enums\StatusSantri;
use App\Models\Akun;
use App\Models\CutiJenis;
use App\Models\GajiKomponen;
use App\Models\Outlet;
use App\Models\Pegawai;
use App\Models\Santri;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Data demo Fase 7 — Keuangan lanjutan, unit TMI, bertanggal bulan ini (bulan lalu sudah ditutup oleh demo Fase 6):
 * koperasi & laundry (outlet, produk, stok, top-up, transaksi saldo & tunai, satu top-up menunggu), tabungan,
 * kampanye & donasi, aset tetap, utang usaha, pinjaman pegawai, tarif honor & komponen gaji pegawai,
 * penggajian bulan lalu (draf), RAPBS tahun ini (disahkan Mudir), dan satu pengajuan cuti.
 * Semua lewat ActionRunner; idempoten (dilewati bila outlet demo sudah ada).
 */
class DemoKeuanganLanjutanSeeder extends Seeder
{
    private ActionRunner $runner;

    private Actor $bendahara;

    public function run(ActionRunner $runner): void
    {
        $unit = Unit::query()->where('kode', 'TMI')->first();

        if ($unit === null || Akun::query()->doesntExist()) {
            return;
        }

        if (Outlet::query()->withoutGlobalScopes()->where('kode', 'KOP')->exists()) {
            $this->command?->info('Data keuangan lanjutan demo sudah ada — dilewati.');

            return;
        }

        $this->runner = $runner;
        $this->bendahara = $this->aktor('bendahara@nuqth.test');
        $kasir = $this->aktor('kasir-koperasi@nuqth.test');
        $hariIni = Carbon::today()->toDateString();
        $kas = $this->akun('1101');
        $bank = $this->akun('1111');

        $santri = Santri::query()->withoutGlobalScopes()->where('unit_id', $unit->id)->where('status', StatusSantri::Aktif->value)
            ->orderBy('id')->limit(6)->get();

        // ---------------------------------------------------------------- koperasi & laundry
        $toko = $this->jalankan(SimpanOutlet::class, ['kode' => 'KOP', 'nama' => 'Koperasi Putra', 'tipe' => 'barang', 'unit_id' => $unit->id, 'akun_kas_id' => $kas])->data['id'];
        $laundry = $this->jalankan(SimpanOutlet::class, ['kode' => 'LDR', 'nama' => 'Laundry Asrama', 'tipe' => 'jasa', 'unit_id' => $unit->id, 'akun_kas_id' => $kas])->data['id'];
        $barang = [];

        foreach ([['RT01', 'Roti cokelat', 5_000, 3_200, 40], ['AM01', 'Air mineral 600 ml', 4_000, 2_500, 60], ['BT01', 'Buku tulis 38 lembar', 6_000, 4_000, 30]] as [$kode, $nama, $jual, $beli, $qty]) {
            $id = $this->jalankan(SimpanProduk::class, ['outlet_id' => $toko, 'kode' => $kode, 'nama' => $nama, 'harga_jual' => $jual])->data['id'];
            $this->jalankan(BeliStok::class, ['produk_id' => $id, 'qty' => $qty, 'harga_satuan' => $beli, 'keterangan' => 'Stok awal demo']);
            $barang[] = $id;
        }

        $cuci = $this->jalankan(SimpanProduk::class, ['outlet_id' => $laundry, 'kode' => 'CK', 'nama' => 'Cuci kiloan', 'satuan' => 'kg', 'harga_jual' => 7_000])->data['id'];
        $this->jalankan(SimpanProduk::class, ['outlet_id' => $laundry, 'kode' => 'ST', 'nama' => 'Setrika', 'satuan' => 'kg', 'harga_jual' => 4_000]);

        foreach ($santri->take(4) as $i => $s) {
            $t = $this->jalankan(AjukanTopup::class, ['santri_id' => $s->id, 'jumlah' => 100_000 + 50_000 * $i, 'metode' => 'tunai']);
            $this->jalankan(VerifikasiTopup::class, ['id' => $t->data['id'], 'setujui' => true, 'akun_kas_id' => $kas]);
            $this->jalankan(CatatPenjualan::class, ['outlet_id' => $toko, 'metode' => 'saldo', 'santri_id' => $s->id,
                'item' => [['produk_id' => $barang[0], 'qty' => 2], ['produk_id' => $barang[1], 'qty' => 1]]], $kasir);
        }

        if ($santri->count() > 1) {
            $this->jalankan(CatatPenjualan::class, ['outlet_id' => $laundry, 'metode' => 'saldo', 'santri_id' => $santri[1]->id, 'item' => [['produk_id' => $cuci, 'qty' => 3]]], $kasir);
        }

        $this->jalankan(CatatPenjualan::class, ['outlet_id' => $toko, 'metode' => 'tunai', 'uang_diterima' => 20_000, 'item' => [['produk_id' => $barang[2], 'qty' => 2]]], $kasir);

        if ($santri->count() > 4) {
            $this->jalankan(AjukanTopup::class, ['santri_id' => $santri[4]->id, 'jumlah' => 150_000, 'metode' => 'transfer', 'tanggal_transfer' => $hariIni]);
        }

        // ---------------------------------------------------------------- tabungan & donasi
        foreach ($santri->take(5) as $i => $s) {
            $this->jalankan(MutasiTabunganSantri::class, ['santri_id' => $s->id, 'jenis' => 'setor', 'jumlah' => 50_000 * ($i + 1), 'akun_kas_id' => $kas, 'tanggal' => $hariIni]);
        }

        $kampanye = $this->jalankan(SimpanKampanyeDonasi::class, ['kode' => 'MASJID', 'nama' => 'Renovasi Masjid Pondok', 'target' => 150_000_000,
            'dana' => 'dengan_pembatasan', 'mulai' => Carbon::today()->startOfMonth()->toDateString(), 'deskripsi' => 'Perluasan serambi dan tempat wudhu.'])->data['id'];
        $this->jalankan(CatatDonasi::class, ['nama_donatur' => 'H. Mahmud', 'jumlah' => 5_000_000, 'kampanye_donasi_id' => $kampanye, 'akun_kas_id' => $bank, 'tanggal' => $hariIni]);
        $this->jalankan(CatatDonasi::class, ['nama_donatur' => 'Jamaah Masjid', 'anonim' => true, 'jumlah' => 750_000, 'akun_kas_id' => $kas, 'tanggal' => $hariIni]);
        $this->jalankan(CatatDonasi::class, ['nama_donatur' => 'Ibu Aminah', 'jenis' => 'wakaf', 'jumlah' => 2_000_000, 'akun_kas_id' => $bank, 'tanggal' => $hariIni]);

        // ---------------------------------------------------------------- aset, utang, anggaran
        $this->jalankan(CatatAsetTetap::class, ['nama' => 'Mesin cuci laundry 15 kg', 'kategori' => 'peralatan', 'tanggal_perolehan' => $hariIni,
            'harga_perolehan' => 4_500_000, 'umur_bulan' => 60, 'cara_perolehan' => 'kas', 'akun_kas_id' => $bank, 'unit_id' => $unit->id, 'lokasi' => 'Laundry asrama']);

        $vendor = Vendor::query()->orderBy('id')->value('id');

        if ($vendor !== null) {
            $this->jalankan(CatatUtang::class, ['vendor_id' => $vendor, 'tanggal' => $hariIni, 'jatuh_tempo' => Carbon::today()->addDays(30)->toDateString(),
                'keterangan' => 'Pengadaan kitab kuning semester genap', 'akun_debit_id' => $this->akun('5203'), 'jumlah' => 2_400_000, 'unit_id' => $unit->id]);
        }

        $rapbs = $this->jalankan(SimpanAnggaran::class, ['tahun' => Carbon::today()->year, 'jenis' => 'rapbs', 'nama' => 'RAPBS TMI '.Carbon::today()->year, 'unit_id' => $unit->id,
            'baris' => [
                ['akun_id' => $this->akun('5101'), 'uraian' => 'Gaji & honor pengajar', 'jumlah' => 240_000_000],
                ['akun_id' => $this->akun('5203'), 'uraian' => 'Pemeliharaan sarana', 'jumlah' => 36_000_000],
                ['akun_id' => $this->akun('5207'), 'uraian' => 'Penyusutan aset tetap', 'jumlah' => 12_000_000],
            ]])->data['id'];
        $this->jalankan(SahkanAnggaran::class, ['id' => $rapbs], $this->aktor('mudir@nuqth.test'));

        // ---------------------------------------------------------------- kepegawaian: honor, gaji, pinjaman, cuti
        $pegawai = Pegawai::query()->withoutGlobalScopes()->whereHas('user', fn ($q) => $q->whereIn('email', ['ustadz@nuqth.test', 'wali-kelas@nuqth.test']))->get();
        $kode = GajiKomponen::query()->pluck('id', 'kode');

        if ($pegawai->isNotEmpty() && isset($kode['GAPOK'], $kode['TRANSPORT'], $kode['PPH21'])) {
            $this->jalankan(SimpanHonorTarif::class, ['tarif_per_jam' => 25_000, 'berlaku_mulai' => Carbon::today()->startOfYear()->toDateString()]);

            foreach ($pegawai as $p) {
                $this->jalankan(AturGajiPegawai::class, ['pegawai_id' => $p->id, 'komponen' => [
                    ['gaji_komponen_id' => $kode['GAPOK'], 'nominal' => 1_500_000],
                    ['gaji_komponen_id' => $kode['TRANSPORT'], 'nominal' => 15_000],
                    ['gaji_komponen_id' => $kode['PPH21'], 'nominal' => 250], // 2,5%
                ]]);
            }

            $this->jalankan(CairkanPinjaman::class, ['pegawai_id' => $pegawai[0]->id, 'jumlah' => 900_000, 'tenor_bulan' => 3, 'akun_kas_id' => $kas, 'keterangan' => 'Biaya berobat keluarga']);

            $lalu = Carbon::today()->subMonthNoOverflow();
            $this->jalankan(HitungGaji::class, ['tahun' => $lalu->year, 'bulan' => $lalu->month, 'unit_id' => $unit->id]);

            $ustadz = User::query()->where('email', 'ustadz@nuqth.test')->first();
            $cuti = CutiJenis::query()->where('kode', 'PENTING')->value('id');

            if ($ustadz !== null && $cuti !== null) {
                $mulai = Carbon::today()->addWeek()->startOfWeek();
                $this->jalankan(AjukanCuti::class, ['cuti_jenis_id' => $cuti, 'mulai' => $mulai->toDateString(), 'selesai' => $mulai->copy()->addDay()->toDateString(),
                    'alasan' => 'Menghadiri pernikahan saudara di luar kota'], Actor::fromUser($ustadz));
            }
        }

        $this->command?->info('Data keuangan lanjutan demo dibuat (koperasi, tabungan, donasi, aset, utang, anggaran, gaji, cuti).');
    }

    private function akun(string $kode): int
    {
        return (int) (Akun::query()->where('kode', $kode)->value('id') ?? throw new RuntimeException("Akun {$kode} tidak ada."));
    }

    private function aktor(string $email): Actor
    {
        $user = User::query()->where('email', $email)->first();

        return $user !== null ? Actor::fromUser($user) : Actor::system();
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function jalankan(string $action, array $input, ?Actor $actor = null): ActionResult
    {
        $hasil = $this->runner->run(app($action), $actor ?? $this->bendahara, $input);

        if (! $hasil->isOk()) {
            throw new RuntimeException("DemoKeuanganLanjutanSeeder: {$action} gagal — {$hasil->message}");
        }

        return $hasil;
    }
}
