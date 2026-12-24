<?php

namespace Database\Seeders;

use App\Accounting\Pembatalan;
use App\Actions\Keuangan\AjukanPembatalan;
use App\Actions\Keuangan\AjukanTutupBuku;
use App\Actions\Keuangan\AturCicilan;
use App\Actions\Keuangan\BeriPotongan;
use App\Actions\Keuangan\CatatBuktiTransfer;
use App\Actions\Keuangan\CatatKasTransaksi;
use App\Actions\Keuangan\CatatOpnameKas;
use App\Actions\Keuangan\PutuskanPersetujuan;
use App\Actions\Keuangan\SimpanJenisTagihan;
use App\Actions\Keuangan\SimpanRekonsiliasiBank;
use App\Actions\Keuangan\SimpanSaldoAwal;
use App\Actions\Keuangan\SimpanVendor;
use App\Actions\Keuangan\TerbitkanTagihanMassal;
use App\Actions\Keuangan\TerimaPembayaran;
use App\Actions\Keuangan\TolakBuktiTransfer;
use App\Actions\Keuangan\VerifikasiBuktiTransfer;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Checkers\Keuangan\PapanKendali;
use App\Enums\StatusSantri;
use App\Models\Akun;
use App\Models\BuktiTransfer;
use App\Models\Jurnal;
use App\Models\Pembayaran;
use App\Models\Santri;
use App\Models\Tagihan;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vendor;
use App\Queries\Keuangan\SaldoAkun;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Data demo Fase 6 — Keuangan inti (SPEC §6.11, §9), unit TMI, relatif terhadap hari ini:
 * saldo awal per tanggal 1 bulan lalu, SPP + uang makan dua bulan (bulan lalu & bulan ini), pola bayar
 * lunas/sebagian/menunggak (tunai & transfer berkode unik), beasiswa & diskon, satu cicilan, bukti transfer
 * menunggu (dua di antaranya > 2 hari), kas harian, satu transaksi besar menunggu persetujuan, opname &
 * rekonsiliasi bulan lalu, tutup buku bulan lalu (bendahara mengajukan, mudir menyetujui), dan satu
 * pengajuan void yang menunggu. Semua lewat ActionRunner; deterministik & idempoten.
 */
class DemoKeuanganSeeder extends Seeder
{
    private ActionRunner $runner;

    private Actor $bendahara;

    private Actor $mudir;

    public function run(ActionRunner $runner): void
    {
        if (Jurnal::query()->exists()) {
            $this->command?->info('Data keuangan demo sudah ada — dilewati.');

            return;
        }

        $unit = Unit::query()->where('kode', 'TMI')->first();

        if ($unit === null || Akun::query()->doesntExist()) {
            return;
        }

        $this->runner = $runner;
        $mulai = microtime(true);
        $this->bendahara = $this->aktor('bendahara@nuqth.test');
        $this->mudir = $this->aktor('mudir@nuqth.test');

        $hariIni = Carbon::today();
        $lalu = $hariIni->copy()->subMonthNoOverflow()->startOfMonth();
        $ini = $hariIni->copy()->startOfMonth();
        $tgl = fn (Carbon $bulan, int $hari): string => $bulan->copy()->day(min($hari, $bulan->copy()->endOfMonth()->day))->min($hariIni)->toDateString();

        // 1. Saldo awal & vendor.
        $this->jalankan(SimpanSaldoAwal::class, ['tanggal' => $lalu->toDateString(), 'seimbangkan' => true, 'baris' => [
            ['akun_id' => $this->akun('1101'), 'saldo' => 6_500_000],
            ['akun_id' => $this->akun('1102'), 'saldo' => 750_000],
            ['akun_id' => $this->akun('1111'), 'saldo' => 86_400_000],
            ['akun_id' => $this->akun('1112'), 'saldo' => 42_000_000, 'dana' => 'dengan_pembatasan'],
            ['akun_id' => $this->akun('1502'), 'saldo' => 1_250_000_000],
            ['akun_id' => $this->akun('1504'), 'saldo' => 185_000_000],
            ['akun_id' => $this->akun('2102'), 'saldo' => 12_500_000],
        ]], $this->bendahara);

        foreach ([
            ['kode' => 'V-001', 'nama' => 'CV Berkah Pangan', 'kategori' => 'Bahan makanan', 'telepon' => '081234500001'],
            ['kode' => 'V-002', 'nama' => 'Toko Kitab Al-Hikmah', 'kategori' => 'Kitab & ATK', 'telepon' => '081234500002'],
            ['kode' => 'V-003', 'nama' => 'PLN & PDAM (rekening)', 'kategori' => 'Utilitas'],
        ] as $v) {
            $this->jalankan(SimpanVendor::class, $v + ['is_aktif' => true], $this->bendahara);
        }

        // 2. Jenis tagihan.
        $spp = $this->jalankan(SimpanJenisTagihan::class, ['unit_id' => $unit->id, 'kode' => 'SPP', 'nama' => 'Syahriah (SPP)', 'kategori' => 'spp',
            'akun_pendapatan_id' => $this->akun('4101'), 'dana' => 'tanpa_pembatasan', 'nominal_bawaan' => 750_000, 'periodik' => 'bulanan', 'jatuh_tempo_hari' => 10, 'is_aktif' => true], $this->bendahara)->data['id'];
        $makan = $this->jalankan(SimpanJenisTagihan::class, ['unit_id' => $unit->id, 'kode' => 'MAKAN', 'nama' => 'Uang Makan', 'kategori' => 'makan',
            'akun_pendapatan_id' => $this->akun('4102'), 'dana' => 'tanpa_pembatasan', 'nominal_bawaan' => 600_000, 'periodik' => 'bulanan', 'jatuh_tempo_hari' => 10, 'is_aktif' => true], $this->bendahara)->data['id'];
        $this->jalankan(SimpanJenisTagihan::class, ['unit_id' => null, 'kode' => 'INFAK-GDG', 'nama' => 'Infak Pembangunan Gedung', 'kategori' => 'lainnya',
            'akun_pendapatan_id' => $this->akun('4202'), 'dana' => 'dengan_pembatasan', 'nominal_bawaan' => 250_000, 'periodik' => 'sekali', 'jatuh_tempo_hari' => 28, 'is_aktif' => true], $this->bendahara);

        // 3. Bulan lalu: tagihan, pembayaran, kas, opname, rekonsiliasi.
        foreach ([$spp, $makan] as $jenis) {
            $this->jalankan(TerbitkanTagihanMassal::class, ['unit_id' => $unit->id, 'tagihan_jenis_id' => $jenis, 'periode' => $lalu->format('Y-m'),
                'tanggal' => $lalu->toDateString(), 'jatuh_tempo' => $tgl($lalu, 10)], $this->bendahara);
        }

        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->where('unit_id', $unit->id)
            ->where('status', StatusSantri::Aktif->value)->orderBy('id')->get(['id', 'nama', 'kode_unik_bayar']);

        foreach ($santri->values() as $i => $s) {
            $pola = $i % 10;

            if ($pola <= 6) { // 70% lunas bulan lalu
                $this->bayar($s, 1_350_000, $tgl($lalu, 3 + $i % 20), $i % 3 !== 0);
            } elseif ($pola === 7) { // 10% bayar sebagian
                $this->bayar($s, 750_000, $tgl($lalu, 15 + $i % 10), false);
            } // 20% menunggak
        }

        $kasLalu = [
            ['keluar', '1101', '5102', 9_850_000, 'Belanja bahan makanan dapur santri pekan 1–2', 3, 'V-001'],
            ['keluar', '1111', '5202', 4_275_000, 'Tagihan listrik, air & internet', 6, 'V-003'],
            ['keluar', '1111', '5101', 38_400_000, 'Honor pengajar & musyrif', 25, null],
            ['keluar', '1101', '5104', 1_650_000, 'Pembelian kitab & bahan ajar', 12, 'V-002'],
            ['masuk', '1101', '4201', 2_340_000, 'Infak Jumat jamaah masjid pondok', 8, null],
            ['mutasi', '1101', '1111', 3_000_000, 'Setor kas tunai ke Bank Utama', 20, null],
        ];

        foreach ($kasLalu as [$jenis, $kas, $lawan, $jumlah, $ket, $hari, $vendor]) {
            $this->kas($unit, $jenis, $kas, $lawan, $jumlah, $ket, $tgl($lalu, $hari), $vendor);
        }

        $akhirLalu = $lalu->copy()->endOfMonth()->toDateString();

        // Setor kelebihan kas tunai ke bank di akhir bulan (sisakan ±Rp5 juta untuk operasional).
        $setor = SaldoAkun::bersih($this->akun('1101'), $tgl($lalu, 28)) - 5_000_000;

        if ($setor > 0) {
            $this->kas($unit, 'mutasi', '1101', '1111', $setor, 'Setor kelebihan kas tunai ke Bank Utama', $tgl($lalu, 28), null);
        }

        foreach ([['1101', -12_500], ['1102', 0]] as [$kode, $selisih]) {
            $buku = SaldoAkun::bersih($this->akun($kode), $akhirLalu);
            $this->jalankan(CatatOpnameKas::class, ['akun_kas_id' => $this->akun($kode), 'tanggal' => $akhirLalu, 'saldo_fisik' => max(0, $buku + $selisih),
                'keterangan' => $selisih !== 0 ? 'Selisih kurang; uang receh tercecer saat penukaran.' : null], $this->bendahara);
        }

        foreach ([['1111', 6_500, 18_750], ['1112', 0, 52_300]] as [$kode, $biaya, $bunga]) {
            $buku = SaldoAkun::bersih($this->akun($kode), $akhirLalu);
            $this->jalankan(SimpanRekonsiliasiBank::class, ['akun_kas_id' => $this->akun($kode), 'tahun' => $lalu->year, 'bulan' => $lalu->month,
                'saldo_rekening_koran' => $buku - $biaya + $bunga, 'biaya_bank' => $biaya, 'pendapatan_bunga' => $bunga], $this->bendahara);
        }

        // 4. Tutup buku bulan lalu: bendahara mengajukan, mudir menyetujui (pemisahan tugas).
        $tutup = $this->jalankan(AjukanTutupBuku::class, ['tahun' => $lalu->year, 'bulan' => $lalu->month, 'alasan' => 'Opname & rekonsiliasi lengkap.'], $this->bendahara);
        $this->jalankan(PutuskanPersetujuan::class, ['id' => $tutup->data['persetujuan_id'], 'keputusan' => 'setujui', 'catatan' => 'Sudah diperiksa.'], $this->mudir);

        // 5. Bulan ini: tagihan, potongan, cicilan, pembayaran (sebagian besar belum), bukti transfer, kas.
        foreach ([$spp, $makan] as $jenis) {
            $this->jalankan(TerbitkanTagihanMassal::class, ['unit_id' => $unit->id, 'tagihan_jenis_id' => $jenis, 'periode' => $ini->format('Y-m'),
                'tanggal' => $ini->toDateString(), 'jatuh_tempo' => $ini->copy()->day(10)->toDateString()], $this->bendahara);
        }

        $tagihanSpp = fn (int $santriId): Tagihan => Tagihan::query()->withoutGlobalScopes(['unit'])->where('santri_id', $santriId)
            ->where('tagihan_jenis_id', $spp)->where('periode', $ini->format('Y-m'))->firstOrFail();

        foreach ($santri->slice(1, 3) as $s) { // beasiswa tahfidz penuh
            $this->jalankan(BeriPotongan::class, ['tagihan_id' => $tagihanSpp($s->id)->id, 'jenis' => 'beasiswa', 'jumlah' => 750_000,
                'keterangan' => 'Beasiswa tahfidz (hafalan ≥ 10 juz)', 'tanggal' => $ini->toDateString()], $this->bendahara);
        }

        foreach ($santri->slice(12, 2) as $s) { // diskon yatim 50%
            $this->jalankan(BeriPotongan::class, ['tagihan_id' => $tagihanSpp($s->id)->id, 'jenis' => 'diskon', 'jumlah' => 375_000,
                'keterangan' => 'Keringanan 50% santri yatim', 'tanggal' => $ini->toDateString()], $this->bendahara);
        }

        $this->jalankan(AturCicilan::class, ['tagihan_id' => $tagihanSpp($santri[9]->id)->id, 'cicilan' => [
            ['jumlah' => 375_000, 'jatuh_tempo' => $ini->copy()->day(10)->toDateString()],
            ['jumlah' => 375_000, 'jatuh_tempo' => $ini->copy()->day(25)->toDateString()],
        ]], $this->bendahara);

        $pembayaranIni = [];

        foreach ($santri->values() as $i => $s) {
            if ($i % 10 <= 3 && $i % 10 !== 1) { // ±30% sudah membayar bulan ini
                $pembayaranIni[] = $this->bayar($s, 1_350_000, $tgl($ini, 2 + $i % 9), $i % 3 !== 0);
            }
        }

        $menunggu = $santri->values()->filter(fn ($s, int $i): bool => in_array($i % 10, [4, 5], true))->take(5)->values();

        $semula = Carbon::getTestNow();

        foreach ($menunggu as $n => $s) {
            Carbon::setTestNow($n < 2 ? $hariIni->copy()->subDays(4)->setTime(9, 0) : $semula);
            $this->jalankan(CatatBuktiTransfer::class, ['santri_id' => $s->id, 'tanggal_transfer' => Carbon::today()->toDateString(),
                'jumlah_transfer' => 1_350_000 + (int) $s->kode_unik_bayar, 'bank_pengirim' => ['BSI', 'BRI', 'Mandiri', 'BCA', 'BNI'][$n],
                'nama_pengirim' => istilah('wali').' '.$s->nama, 'sumber' => 'wali'], $this->bendahara);
        }
        Carbon::setTestNow($semula);

        // Satu bukti diverifikasi, satu ditolak (dana tidak ditemukan di mutasi).
        $bukti = BuktiTransfer::query()->withoutGlobalScopes(['unit'])->where('status', 'menunggu')->orderByDesc('id')->limit(2)->pluck('id');
        $this->jalankan(VerifikasiBuktiTransfer::class, ['id' => $bukti[0], 'akun_kas_id' => $this->akun('1111')], $this->bendahara);
        $this->jalankan(TolakBuktiTransfer::class, ['id' => $bukti[1], 'alasan' => 'Dana tidak ditemukan di mutasi rekening.'], $this->bendahara);

        foreach ([
            ['keluar', '1101', '5102', 4_920_000, 'Belanja bahan makanan dapur pekan 1', 2, 'V-001'],
            ['keluar', '1102', '5204', 185_000, 'ATK kantor sekretariat', 4, null],
            ['masuk', '1101', '4201', 1_870_000, 'Infak Jumat jamaah masjid pondok', 6, null],
            ['masuk', '1112', '4202', 15_000_000, 'Wakaf pembangunan gedung asrama (Bpk. H. Sulaiman)', 3, null],
        ] as [$jenis, $kas, $lawan, $jumlah, $ket, $hari, $vendor]) {
            $this->kas($unit, $jenis, $kas, $lawan, $jumlah, $ket, $tgl($ini, $hari), $vendor, $jenis === 'masuk' && $kas === '1112' ? 'dengan_pembatasan' : null);
        }

        // Transaksi besar ≥ ambang: menunggu keputusan mudir.
        $this->kas($unit, 'keluar', '1111', '1504', 8_750_000, 'Pengadaan 2 unit proyektor & layar kelas', $tgl($ini, 5), null, setujui: false);

        // 6. Satu pengajuan void yang menunggu (salah input metode).
        $salah = collect($pembayaranIni)->filter()->last();

        if ($salah !== null) {
            $this->jalankan(AjukanPembatalan::class, ['subjek_type' => Pembatalan::PEMBAYARAN, 'subjek_id' => $salah,
                'alasan' => 'Salah input: dibayar oleh wali santri lain, akan dicatat ulang.'], $this->bendahara);
        }

        PapanKendali::lupakan();

        $this->command?->info(sprintf('Keuangan demo: %d tagihan, %d pembayaran, %d jurnal (%.1f s).',
            Tagihan::query()->withoutGlobalScopes()->count(), Pembayaran::query()->withoutGlobalScopes()->count(),
            Jurnal::query()->count(), microtime(true) - $mulai));
    }

    private function bayar(Santri $s, int $jumlah, string $tanggal, bool $transfer): ?int
    {
        // Beasiswa/diskon dapat mengurangi sisa: bayar paling banyak sebesar sisa tagihan (lebih bayar ditolak, D-076).
        $sisa = (int) Tagihan::query()->withoutGlobalScopes(['unit'])->where('santri_id', $s->id)->where('status', '<>', 'batal')
            ->selectRaw('COALESCE(SUM(jumlah - diskon - terbayar), 0) AS s')->value('s');
        $jumlah = min($jumlah, $sisa);

        if ($jumlah <= 0) {
            return null;
        }

        $hasil = $this->runner->run(app(TerimaPembayaran::class), $this->bendahara, [
            'santri_id' => $s->id, 'jumlah' => $jumlah, 'tanggal' => $tanggal,
            'metode' => $transfer ? 'transfer' : 'tunai', 'akun_kas_id' => $this->akun($transfer ? '1111' : '1101'),
            'pakai_kode_unik' => $transfer, 'penyetor' => istilah('wali').' '.$s->nama,
        ]);

        return $hasil->isOk() ? (int) $hasil->data['id'] : null;
    }

    private function kas(Unit $unit, string $jenis, string $kas, string $lawan, int $jumlah, string $ket, string $tanggal, ?string $vendor, ?string $dana = null, bool $setujui = true): void
    {
        $hasil = $this->jalankan(CatatKasTransaksi::class, array_filter([
            'jenis' => $jenis, 'unit_id' => $unit->id, 'tanggal' => $tanggal, 'akun_kas_id' => $this->akun($kas), 'akun_lawan_id' => $this->akun($lawan),
            'jumlah' => $jumlah, 'keterangan' => $ket, 'dana' => $dana,
            'vendor_id' => $vendor !== null ? Vendor::query()->where('kode', $vendor)->value('id') : null,
        ], fn ($v): bool => $v !== null), $this->bendahara);

        // Transaksi ≥ ambang: mudir memutus (pemisahan tugas), kecuali yang sengaja dibiarkan menunggu.
        if ($setujui && isset($hasil->data['persetujuan_id'])) {
            $this->jalankan(PutuskanPersetujuan::class, ['id' => $hasil->data['persetujuan_id'], 'keputusan' => 'setujui', 'catatan' => 'Sesuai anggaran.'], $this->mudir);
        }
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
    private function jalankan(string $action, array $input, Actor $actor): ActionResult
    {
        $hasil = $this->runner->run(app($action), $actor, $input);

        if (! $hasil->isOk()) {
            throw new RuntimeException("DemoKeuanganSeeder: {$action} gagal — {$hasil->message}");
        }

        return $hasil;
    }
}
