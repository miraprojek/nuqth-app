<?php

namespace App\Checkers\Keuangan;

use App\Accounting\AntreanPersetujuan;
use App\Accounting\PetaAkun;
use App\Accounting\Rupiah;
use App\Enums\Lampu;
use App\Enums\StatusBuktiTransfer;
use App\Enums\StatusDokumen;
use App\Enums\StatusPersetujuan;
use App\Enums\StatusSantri;
use App\Enums\StatusTagihan;
use App\Enums\StatusTransaksi;
use App\Enums\SumberJurnal;
use App\Models\Akun;
use App\Models\PeriodeAkuntansi;
use App\Queries\Keuangan\SaldoAkun;
use App\Queries\Keuangan\UmurPiutang;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Papan Kendali Keuangan (SPEC §9 butir 5): ±25 pemeriksaan otomatis merah/kuning/hijau, dijalankan saat
 * halaman keuangan dibuka dengan cache singkat. Setiap pemeriksaan = satu metode `cek<Kunci>()`.
 */
final class PapanKendali
{
    public const CACHE_KEY = 'keuangan.papan_kendali';

    public const CACHE_DETIK = 60;

    /** kunci => [judul, kategori, tautan] */
    public const PEMERIKSAAN = [
        'jurnal_seimbang' => ['Setiap jurnal seimbang', 'Integritas jurnal', 'jurnal'],
        'dana_seimbang' => ['Debit = kredit per dana', 'Integritas jurnal', 'jurnal'],
        'baris_minimal' => ['Jurnal minimal dua baris', 'Integritas jurnal', 'jurnal'],
        'total_jurnal' => ['Total jurnal sesuai barisnya', 'Integritas jurnal', 'jurnal'],
        'akun_header' => ['Tidak ada posting ke akun header', 'Integritas jurnal', 'akun'],
        'void_pembalik' => ['Jurnal void punya pembalik', 'Integritas jurnal', 'jurnal'],
        'posting_periode_ditutup' => ['Tidak ada posting di periode tertutup', 'Integritas jurnal', 'jurnal'],
        'akun_sistem' => ['Akun sistem & kas/bank tersedia', 'Integritas jurnal', 'akun'],
        'saldo_kas_negatif' => ['Saldo kas & bank tidak negatif', 'Kas & bank', 'kas'],
        'kas_tunai_batas' => ['Kas tunai di bawah batas simpan', 'Kas & bank', 'kas'],
        'opname_bulan_ini' => ['Opname kas bulan ini', 'Kas & bank', 'opname'],
        'selisih_opname' => ['Opname terakhir tanpa selisih', 'Kas & bank', 'opname'],
        'rekonsiliasi_bulan_lalu' => ['Rekonsiliasi bank bulan lalu', 'Kas & bank', 'rekonsiliasi'],
        'selisih_rekonsiliasi' => ['Rekonsiliasi terakhir cocok', 'Kas & bank', 'rekonsiliasi'],
        'pembayaran_tanpa_jurnal' => ['Setiap pembayaran berjurnal', 'Piutang & pembayaran', 'pembayaran'],
        'tagihan_tanpa_jurnal' => ['Setiap tagihan berjurnal', 'Piutang & pembayaran', 'tagihan'],
        'piutang_subledger' => ['Piutang buku besar = subledger tagihan', 'Piutang & pembayaran', 'tagihan'],
        'terbayar_alokasi' => ['Terbayar tagihan = alokasi pembayaran', 'Piutang & pembayaran', 'tagihan'],
        'status_tagihan' => ['Status tagihan sesuai angka', 'Piutang & pembayaran', 'tagihan'],
        'bukti_transfer_lama' => ['Bukti transfer terverifikasi tepat waktu', 'Piutang & pembayaran', 'bukti_transfer'],
        'piutang_90_hari' => ['Tidak ada piutang > 90 hari', 'Piutang & pembayaran', 'tagihan'],
        'tagihan_bulan_ini' => ['Tagihan bulanan bulan ini sudah terbit', 'Piutang & pembayaran', 'tagihan'],
        'persetujuan_menunggu' => ['Antrean persetujuan', 'Persetujuan & tutup buku', 'persetujuan'],
        'persetujuan_lama' => ['Persetujuan diputuskan ≤ 3 hari', 'Persetujuan & tutup buku', 'persetujuan'],
        'pemecahan_transaksi' => ['Tidak ada indikasi transaksi dipecah', 'Persetujuan & tutup buku', 'kas'],
        'periode_lalu_ditutup' => ['Periode bulan lalu sudah ditutup', 'Persetujuan & tutup buku', 'tutup_buku'],
        'tahun_lalu_ditutup' => ['Tahun buku lalu sudah ditutup', 'Persetujuan & tutup buku', 'tutup_buku'],
        'saldo_awal' => ['Saldo awal pembukuan diposting', 'Persetujuan & tutup buku', 'saldo_awal'],
        'titipan_subledger' => ['Titipan buku besar = subledger titipan', 'Modul lanjutan', 'titipan'],
        'tabungan_subledger' => ['Tabungan buku besar = saldo rekening', 'Modul lanjutan', 'tabungan'],
        'saldo_santri_subledger' => ['Saldo koperasi buku besar = mutasi saldo', 'Modul lanjutan', 'topup'],
        'saldo_pegawai_subledger' => ['Saldo pegawai buku besar = mutasi saldo', 'Modul lanjutan', 'reward'],
        'persediaan_subledger' => ['Persediaan buku besar = nilai stok', 'Modul lanjutan', 'produk'],
        'aset_belum_disusutkan' => ['Penyusutan bulan lalu sudah dijurnal', 'Modul lanjutan', 'aset'],
        'gaji_tanpa_jurnal' => ['Setiap penggajian terposting berjurnal', 'Modul lanjutan', 'gaji'],
        'webhook_galat' => ['Webhook pembayaran daring tanpa galat (7 hari)', 'Modul lanjutan', 'pembayaran_daring'],
    ];

    /** @var array{timpang: int, kurang_baris: int, beda_total: int}|null */
    private ?array $integritas = null;

    private bool $sedangJalan = false;

    /**
     * Semua pemeriksaan (cache CACHE_DETIK detik).
     *
     * @return list<HasilPemeriksaan>
     */
    public function jalankan(bool $segar = false): array
    {
        if ($segar) {
            Cache::forget(self::CACHE_KEY);
        }

        /** @var list<array{kunci: string, judul: string, kategori: string, lampu: string, pesan: string, tautan: string|null}> $data */
        $data = Cache::remember(self::CACHE_KEY, self::CACHE_DETIK, function (): array {
            $this->sedangJalan = true;

            try {
                return array_map(fn (string $kunci): array => $this->periksa($kunci)->toArray(), array_keys(self::PEMERIKSAAN));
            } finally {
                $this->sedangJalan = false;
                $this->integritas = null;
            }
        });

        return array_map(fn (array $a): HasilPemeriksaan => HasilPemeriksaan::fromArray($a), $data);
    }

    public static function lupakan(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function periksa(string $kunci): HasilPemeriksaan
    {
        [$judul, $kategori, $tautan] = self::PEMERIKSAAN[$kunci];
        $metode = 'cek'.Str::studly($kunci);
        /** @var array{0: Lampu, 1: string} $hasil */
        $hasil = $this->{$metode}();

        return new HasilPemeriksaan($kunci, $judul, $kategori, $hasil[0], $hasil[1], $tautan);
    }

    // ------------------------------------------------------------ integritas jurnal

    /**
     * Tiga pemeriksaan jurnal dari satu kali baca `jurnal_baris` (D-246). Hasil hanya dipakai ulang selama jalankan().
     *
     * @return array{timpang: int, kurang_baris: int, beda_total: int}
     */
    private function integritasJurnal(): array
    {
        if ($this->integritas !== null) {
            return $this->integritas;
        }

        $r = DB::table('jurnal as j')
            ->leftJoinSub(DB::table('jurnal_baris')->groupBy('jurnal_id')->selectRaw('jurnal_id, COUNT(*) AS n, SUM(debit) AS d, SUM(kredit) AS k'), 't', 't.jurnal_id', '=', 'j.id')
            ->selectRaw('COALESCE(SUM(t.d <> t.k), 0) AS timpang, COALESCE(SUM(COALESCE(t.n, 0) < 2), 0) AS kurang_baris, COALESCE(SUM(j.total <> COALESCE(t.d, 0)), 0) AS beda_total')
            ->first();
        $hasil = ['timpang' => (int) ($r->timpang ?? 0), 'kurang_baris' => (int) ($r->kurang_baris ?? 0), 'beda_total' => (int) ($r->beda_total ?? 0)];

        if ($this->sedangJalan) {
            $this->integritas = $hasil;
        }

        return $hasil;
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekJurnalSeimbang(): array
    {
        $n = $this->integritasJurnal()['timpang'];

        return $n > 0 ? [Lampu::Merah, "{$n} jurnal tidak seimbang."] : [Lampu::Hijau, 'Semua jurnal seimbang.'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekDanaSeimbang(): array
    {
        $n = DB::query()->fromSub(
            DB::table('jurnal_baris')->groupBy('jurnal_id', 'dana')->havingRaw('SUM(debit) <> SUM(kredit)')->select('jurnal_id'), 't',
        )->distinct()->count('jurnal_id');

        return $n > 0 ? [Lampu::Merah, "{$n} jurnal tidak seimbang per dana (laporan per dana akan timpang)."] : [Lampu::Hijau, 'Seimbang per dana.'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekBarisMinimal(): array
    {
        $n = $this->integritasJurnal()['kurang_baris'];

        return $n > 0 ? [Lampu::Merah, "{$n} jurnal berbaris kurang dari dua."] : [Lampu::Hijau, 'Semua jurnal ≥ 2 baris.'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekTotalJurnal(): array
    {
        $n = $this->integritasJurnal()['beda_total'];

        return $n > 0 ? [Lampu::Merah, "{$n} jurnal: kolom total berbeda dari jumlah debit barisnya."] : [Lampu::Hijau, 'Total jurnal cocok.'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekAkunHeader(): array
    {
        $n = DB::table('jurnal_baris as jb')->join('akun as a', 'a.id', '=', 'jb.akun_id')->where('a.is_header', true)->count();

        return $n > 0 ? [Lampu::Merah, "{$n} baris jurnal memakai akun header."] : [Lampu::Hijau, 'Hanya akun posting yang dipakai.'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekVoidPembalik(): array
    {
        $n = DB::table('jurnal')->where('status', 'void')->whereNull('dibalik_oleh_id')->count();

        return $n > 0 ? [Lampu::Merah, "{$n} jurnal void tanpa jurnal pembalik."] : [Lampu::Hijau, 'Setiap void memiliki pembalik.'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekPostingPeriodeDitutup(): array
    {
        $n = DB::table('jurnal as j')
            ->join('periode_akuntansi as p', function ($join): void {
                $join->whereRaw('p.tahun = YEAR(j.tanggal) AND p.bulan = MONTH(j.tanggal)');
            })
            ->where('p.status', PeriodeAkuntansi::DITUTUP)
            ->whereColumn('j.created_at', '>', 'p.ditutup_pada')
            ->count();

        return $n > 0 ? [Lampu::Merah, "{$n} jurnal diposting ke periode yang sudah ditutup."] : [Lampu::Hijau, 'Periode tertutup terkunci.'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekAkunSistem(): array
    {
        $peta = PetaAkun::muat();
        $wajib = [PetaAkun::PIUTANG_SANTRI, PetaAkun::KAS_TUNAI, PetaAkun::BANK_UTAMA, PetaAkun::PENDAPATAN_LAIN, PetaAkun::POTONGAN_PENDAPATAN,
            PetaAkun::BEBAN_BEASISWA, PetaAkun::BEBAN_SUBSIDI, PetaAkun::BEBAN_SELISIH_KAS, PetaAkun::BEBAN_ADMIN_BANK,
            PetaAkun::PENDAPATAN_JASA_GIRO, PetaAkun::ASET_NETO_TANPA, PetaAkun::ASET_NETO_DENGAN];
        $hilang = array_values(array_filter($wajib, fn (string $k): bool => ! $peta->ada($k)));

        if ($hilang !== []) {
            return [Lampu::Merah, 'Akun sistem belum ada: '.implode(', ', $hilang).'.'];
        }

        $kas = Akun::query()->where('is_kas_bank', true)->where('is_aktif', true)->count();

        return $kas === 0 ? [Lampu::Merah, 'Tidak ada akun kas/bank aktif.'] : [Lampu::Hijau, "{$kas} akun kas/bank aktif."];
    }

    // ------------------------------------------------------------ kas & bank

    /** @return array{0: Lampu, 1: string} */
    private function cekSaldoKasNegatif(): array
    {
        $negatif = [];

        foreach (Akun::query()->where('is_kas_bank', true)->get() as $a) {
            $saldo = SaldoAkun::saldo($a);

            if ($saldo < 0) {
                $negatif[] = "{$a->nama} ".Rupiah::format($saldo);
            }
        }

        return $negatif !== [] ? [Lampu::Merah, 'Saldo negatif: '.implode('; ', $negatif).'.'] : [Lampu::Hijau, 'Tidak ada saldo kas/bank negatif.'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekKasTunaiBatas(): array
    {
        $batas = (int) pengaturan('keuangan.batas_kas_tunai', 10000000);
        $total = 0;

        foreach (Akun::query()->where('is_kas_bank', true)->where('jenis_kas', 'tunai')->get() as $a) {
            $total += SaldoAkun::saldo($a);
        }

        return $batas > 0 && $total > $batas
            ? [Lampu::Kuning, 'Kas tunai '.Rupiah::format($total).' melebihi batas '.Rupiah::format($batas).'; setor ke bank.']
            : [Lampu::Hijau, 'Kas tunai '.Rupiah::format($total).'.'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekOpnameBulanIni(): array
    {
        $hari = Carbon::today();
        $kas = Akun::query()->where('is_kas_bank', true)->where('jenis_kas', 'tunai')->where('is_aktif', true)->pluck('id');

        if ($kas->isEmpty()) {
            return [Lampu::Hijau, 'Tidak ada akun kas tunai.'];
        }

        $sudah = DB::table('opname_kas')->whereIn('akun_kas_id', $kas)->where('tahun', $hari->year)->where('bulan', $hari->month)->distinct()->count('akun_kas_id');

        return $sudah < $kas->count()
            ? [Lampu::Kuning, 'Opname kas '.$hari->translatedFormat('F Y')." belum lengkap ({$sudah}/{$kas->count()} akun)."]
            : [Lampu::Hijau, 'Opname kas bulan ini sudah dicatat.'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekSelisihOpname(): array
    {
        $o = DB::table('opname_kas')->orderByDesc('tanggal')->orderByDesc('id')->first();

        if ($o === null) {
            return [Lampu::Hijau, 'Belum ada opname.'];
        }

        return (int) $o->selisih !== 0
            ? [Lampu::Kuning, 'Opname terakhir berselisih '.Rupiah::format((int) $o->selisih).' (sudah dijurnal penyesuaian; telusuri penyebabnya).']
            : [Lampu::Hijau, 'Opname terakhir cocok.'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekRekonsiliasiBulanLalu(): array
    {
        $lalu = Carbon::today()->subMonthNoOverflow();
        $akhir = $lalu->copy()->endOfMonth()->toDateString();
        $bank = Akun::query()->where('is_kas_bank', true)->where('jenis_kas', 'bank')->where('is_aktif', true)->pluck('id');
        $dipakai = DB::table('jurnal_baris as jb')->join('jurnal as j', 'j.id', '=', 'jb.jurnal_id')
            ->whereIn('jb.akun_id', $bank)->where('j.tanggal', '<=', $akhir)->distinct()->pluck('jb.akun_id');

        if ($dipakai->isEmpty()) {
            return [Lampu::Hijau, 'Belum ada mutasi bank yang perlu direkonsiliasi.'];
        }

        $sudah = DB::table('rekonsiliasi_bank')->whereIn('akun_kas_id', $dipakai)->where('tahun', $lalu->year)->where('bulan', $lalu->month)->count();

        return $sudah < $dipakai->count()
            ? [Lampu::Kuning, 'Rekonsiliasi bank '.$lalu->translatedFormat('F Y')." belum lengkap ({$sudah}/{$dipakai->count()} rekening)."]
            : [Lampu::Hijau, 'Rekonsiliasi bulan lalu lengkap.'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekSelisihRekonsiliasi(): array
    {
        $n = DB::table('rekonsiliasi_bank as r')
            ->whereRaw('r.id = (SELECT MAX(r2.id) FROM rekonsiliasi_bank r2 WHERE r2.akun_kas_id = r.akun_kas_id)')
            ->where('r.selisih', '<>', 0)->count();

        return $n > 0 ? [Lampu::Kuning, "{$n} rekening bank masih berselisih tak terjelaskan pada rekonsiliasi terakhir."] : [Lampu::Hijau, 'Rekonsiliasi terakhir cocok.'];
    }

    // ------------------------------------------------------------ piutang & pembayaran

    /** @return array{0: Lampu, 1: string} */
    private function cekPembayaranTanpaJurnal(): array
    {
        $n = DB::table('pembayaran')->where('status', 'diterima')->whereNull('jurnal_id')->count();

        return $n > 0 ? [Lampu::Merah, "{$n} pembayaran diterima tanpa jurnal."] : [Lampu::Hijau, 'Semua pembayaran berjurnal.'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekTagihanTanpaJurnal(): array
    {
        $n = DB::table('tagihan')->whereNull('deleted_at')->where('status', '<>', StatusTagihan::Batal->value)->whereNull('jurnal_id')->count();

        return $n > 0 ? [Lampu::Merah, "{$n} tagihan aktif tanpa jurnal."] : [Lampu::Hijau, 'Semua tagihan berjurnal.'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekPiutangSubledger(): array
    {
        $peta = PetaAkun::muat();

        if (! $peta->ada(PetaAkun::PIUTANG_SANTRI)) {
            return [Lampu::Merah, 'Akun piutang santri tidak ada.'];
        }

        $gl = SaldoAkun::bersih($peta->id(PetaAkun::PIUTANG_SANTRI));
        $sub = (int) DB::table('tagihan')->whereNull('deleted_at')->where('status', '<>', StatusTagihan::Batal->value)
            ->selectRaw('COALESCE(SUM(jumlah - diskon - terbayar), 0) AS s')->value('s');

        return $gl !== $sub
            ? [Lampu::Merah, 'Piutang buku besar '.Rupiah::format($gl).' ≠ subledger tagihan '.Rupiah::format($sub).' (selisih '.Rupiah::format($gl - $sub).').']
            : [Lampu::Hijau, 'Piutang buku besar = subledger ('.Rupiah::format($gl).').'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekTerbayarAlokasi(): array
    {
        $n = DB::table('tagihan as t')->whereNull('t.deleted_at')
            ->whereRaw("t.terbayar <> (SELECT COALESCE(SUM(a.jumlah), 0) FROM pembayaran_alokasi a JOIN pembayaran p ON p.id = a.pembayaran_id WHERE a.tagihan_id = t.id AND p.status = 'diterima')")
            ->count();

        return $n > 0 ? [Lampu::Merah, "{$n} tagihan: nilai terbayar tidak sama dengan alokasi pembayaran."] : [Lampu::Hijau, 'Terbayar tagihan cocok dengan alokasi.'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekStatusTagihan(): array
    {
        $n = DB::table('tagihan')->whereNull('deleted_at')->where('status', '<>', StatusTagihan::Batal->value)
            ->whereRaw("status <> CASE WHEN jumlah - diskon - terbayar <= 0 THEN 'lunas' WHEN terbayar > 0 THEN 'sebagian' ELSE 'belum' END")
            ->count();

        return $n > 0 ? [Lampu::Merah, "{$n} tagihan berstatus tidak sesuai sisa/pembayarannya."] : [Lampu::Hijau, 'Status tagihan konsisten.'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekBuktiTransferLama(): array
    {
        $hari = max(1, (int) pengaturan('keuangan.hari_verifikasi_bukti', 2));
        $n = DB::table('bukti_transfer')->where('status', StatusBuktiTransfer::Menunggu->value)->where('created_at', '<', now()->subDays($hari))->count();
        $semua = DB::table('bukti_transfer')->where('status', StatusBuktiTransfer::Menunggu->value)->count();

        return $n > 0
            ? [Lampu::Kuning, "{$n} bukti transfer menunggu lebih dari {$hari} hari."]
            : [Lampu::Hijau, $semua > 0 ? "{$semua} bukti transfer menunggu (masih dalam {$hari} hari)." : 'Tidak ada bukti transfer tertunda.'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekPiutang90Hari(): array
    {
        $umur = UmurPiutang::hitung();
        $nilai = $umur['kelompok']['lebih_90'];

        return $nilai > 0 ? [Lampu::Kuning, 'Piutang lewat 90 hari '.Rupiah::format($nilai).'.'] : [Lampu::Hijau, 'Tidak ada piutang lewat 90 hari.'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekTagihanBulanIni(): array
    {
        $periode = Carbon::today()->format('Y-m');
        $jenis = DB::table('tagihan_jenis')->whereNull('deleted_at')->where('is_aktif', true)->where('periodik', 'bulanan')->get(['id', 'unit_id', 'nama']);

        if ($jenis->isEmpty()) {
            return [Lampu::Hijau, 'Tidak ada jenis tagihan bulanan aktif.'];
        }

        $unit = DB::table('santri')->where('status', StatusSantri::Aktif->value)->distinct()->pluck('unit_id');
        $belum = [];

        foreach ($jenis as $j) {
            $target = $j->unit_id !== null ? collect([(int) $j->unit_id])->intersect($unit) : $unit;

            foreach ($target as $u) {
                $ada = DB::table('tagihan')->where('tagihan_jenis_id', $j->id)->where('unit_id', $u)->where('periode', $periode)->exists();

                if (! $ada) {
                    $belum[$j->nama] = true;
                }
            }
        }

        return $belum !== []
            ? [Lampu::Kuning, 'Tagihan '.Carbon::today()->translatedFormat('F Y').' belum terbit: '.implode(', ', array_keys($belum)).'.']
            : [Lampu::Hijau, 'Tagihan bulanan bulan ini sudah terbit.'];
    }

    // ------------------------------------------------------------ persetujuan & tutup buku

    /** @return array{0: Lampu, 1: string} */
    private function cekPersetujuanMenunggu(): array
    {
        $n = DB::table('persetujuan')->where('status', StatusPersetujuan::Menunggu->value)->count();

        return $n > 0 ? [Lampu::Kuning, "{$n} pengajuan menunggu keputusan."] : [Lampu::Hijau, 'Tidak ada antrean persetujuan.'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekPersetujuanLama(): array
    {
        $n = DB::table('persetujuan')->where('status', StatusPersetujuan::Menunggu->value)->where('created_at', '<', now()->subDays(3))->count();

        return $n > 0 ? [Lampu::Kuning, "{$n} pengajuan menunggu lebih dari 3 hari."] : [Lampu::Hijau, 'Persetujuan diputuskan tepat waktu.'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekPemecahanTransaksi(): array
    {
        $ambang = AntreanPersetujuan::ambang();
        $n = DB::query()->fromSub(
            DB::table('kas_transaksi')
                ->where('status', StatusTransaksi::Posted->value)
                ->where('jumlah', '<', $ambang)
                ->where('tanggal', '>=', Carbon::today()->subDays(60)->toDateString())
                ->groupBy('tanggal', 'jenis', 'akun_lawan_id')
                ->havingRaw('COUNT(*) >= 2 AND SUM(jumlah) >= ?', [$ambang])
                ->select('tanggal'),
            't',
        )->count();

        return $n > 0
            ? [Lampu::Kuning, "{$n} kelompok transaksi sehari ke akun yang sama totalnya ≥ ambang ".Rupiah::format($ambang).' (periksa kemungkinan dipecah).']
            : [Lampu::Hijau, 'Tidak ada indikasi pemecahan transaksi (60 hari terakhir).'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekPeriodeLaluDitutup(): array
    {
        $lalu = Carbon::today()->subMonthNoOverflow();
        $terbuka = PeriodeAkuntansi::query()->where('status', PeriodeAkuntansi::TERBUKA)
            ->where(fn ($q) => $q->where('tahun', '<', $lalu->year)->orWhere(fn ($q) => $q->where('tahun', $lalu->year)->where('bulan', '<=', $lalu->month)))
            ->orderBy('tahun')->orderBy('bulan')->get();

        return $terbuka->isNotEmpty()
            ? [Lampu::Kuning, 'Periode belum ditutup: '.$terbuka->map(fn (PeriodeAkuntansi $p): string => $p->label())->implode(', ').'.']
            : [Lampu::Hijau, 'Periode sampai bulan lalu sudah ditutup.'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekTahunLaluDitutup(): array
    {
        $tahun = Carbon::today()->year - 1;
        $ada = DB::table('jurnal')->whereYear('tanggal', $tahun)->exists();
        $desember = PeriodeAkuntansi::query()->where('tahun', $tahun)->where('bulan', 12)->first();

        if (! $ada) {
            return [Lampu::Hijau, "Tidak ada transaksi tahun {$tahun}."];
        }

        return $desember?->ditutup()
            ? [Lampu::Hijau, "Tahun buku {$tahun} sudah ditutup."]
            : [Lampu::Kuning, "Tahun buku {$tahun} belum ditutup (jurnal penutupan belum dibuat)."];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekSaldoAwal(): array
    {
        $ada = DB::table('jurnal')->where('sumber', SumberJurnal::SaldoAwal->value)->where('status', 'posted')->exists();

        return $ada ? [Lampu::Hijau, 'Saldo awal sudah diposting.'] : [Lampu::Kuning, 'Saldo awal pembukuan belum diposting.'];
    }
    // ------------------------------------------------------------ modul lanjutan (Fase 7)

    /**
     * Bandingkan saldo kredit akun liabilitas sistem dengan subledger-nya.
     *
     * @return array{0: Lampu, 1: string}
     */
    private function subledgerLiabilitas(string $kodeSistem, int $sub, string $nama): array
    {
        $peta = PetaAkun::muat();

        if (! $peta->ada($kodeSistem)) {
            return [Lampu::Merah, "Akun {$nama} tidak ada di bagan akun."];
        }

        $gl = -SaldoAkun::bersih($peta->id($kodeSistem));

        return $gl !== $sub
            ? [Lampu::Merah, ucfirst($nama).' buku besar '.Rupiah::format($gl).' ≠ subledger '.Rupiah::format($sub).' (selisih '.Rupiah::format($gl - $sub).').']
            : [Lampu::Hijau, ucfirst($nama).' buku besar = subledger ('.Rupiah::format($gl).').'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekTitipanSubledger(): array
    {
        return $this->subledgerLiabilitas(PetaAkun::TITIPAN_SANTRI,
            (int) DB::table('titipan_mutasi')->where('status', 'aktif')->sum('jumlah'), 'titipan '.mb_strtolower(istilah('santri')));
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekTabunganSubledger(): array
    {
        return $this->subledgerLiabilitas(PetaAkun::UTANG_TABUNGAN, (int) DB::table('tabungan_rekening')->sum('saldo'), 'tabungan');
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekSaldoPegawaiSubledger(): array
    {
        return $this->subledgerLiabilitas(PetaAkun::UTANG_SALDO_PEGAWAI, (int) DB::table('saldo_pegawai_mutasi')->sum('jumlah'), 'saldo pegawai');
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekSaldoSantriSubledger(): array
    {
        return $this->subledgerLiabilitas(PetaAkun::UTANG_SALDO_SANTRI, (int) DB::table('saldo_santri_mutasi')->sum('jumlah'), 'saldo koperasi');
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekPersediaanSubledger(): array
    {
        $peta = PetaAkun::muat();

        if (! $peta->ada(PetaAkun::PERSEDIAAN)) {
            return [Lampu::Merah, 'Akun persediaan tidak ada di bagan akun.'];
        }

        $gl = SaldoAkun::bersih($peta->id(PetaAkun::PERSEDIAAN));
        $sub = (int) DB::table('produk')->sum('nilai_stok');

        // Sejak D-205 nilai stok mengikuti jurnal persis; selisih hanya mungkin dari data lama atau jurnal manual ke akun Persediaan.
        return $gl !== $sub
            ? [Lampu::Kuning, 'Persediaan buku besar '.Rupiah::format($gl).' ≠ nilai stok '.Rupiah::format($sub).' (selisih '.Rupiah::format($gl - $sub).'). Periksa jurnal manual ke akun Persediaan.']
            : [Lampu::Hijau, 'Persediaan buku besar = nilai stok ('.Rupiah::format($gl).').'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekAsetBelumDisusutkan(): array
    {
        $lalu = Carbon::today()->subMonthNoOverflow();
        $n = DB::table('aset_tetap as a')->where('a.status', 'aktif')->where('a.umur_bulan', '>', 0)
            ->where('a.tanggal_perolehan', '<', $lalu->copy()->startOfMonth()->toDateString())
            ->whereRaw('a.akumulasi < a.harga_perolehan - a.nilai_residu')
            ->whereNotExists(fn ($q) => $q->from('penyusutan as p')->whereColumn('p.aset_tetap_id', 'a.id')
                ->where('p.tahun', $lalu->year)->where('p.bulan', $lalu->month))
            ->count();

        return $n > 0
            ? [Lampu::Kuning, "{$n} aset belum disusutkan untuk {$lalu->translatedFormat('F Y')}. Jalankan \"Susutkan bulan lalu\" di Aset Tetap."]
            : [Lampu::Hijau, 'Penyusutan bulan lalu sudah dijurnal.'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekGajiTanpaJurnal(): array
    {
        $n = DB::table('gaji_periode')
            ->where(fn ($q) => $q->where(fn ($p) => $p->whereIn('status', [StatusDokumen::Diposting->value, StatusDokumen::Dibayar->value])->whereNull('jurnal_id'))
                ->orWhere(fn ($p) => $p->where('status', StatusDokumen::Dibayar->value)->whereNull('jurnal_bayar_id')))
            ->count();

        return $n > 0 ? [Lampu::Merah, "{$n} penggajian terposting/dibayar tanpa jurnal."] : [Lampu::Hijau, 'Semua penggajian terposting berjurnal.'];
    }

    /** @return array{0: Lampu, 1: string} */
    private function cekWebhookGalat(): array
    {
        $baris = DB::table('payment_gateway_events')->whereIn('hasil', ['galat', 'ditolak_signature'])
            ->where('created_at', '>=', now()->subDays(7))->selectRaw('hasil, COUNT(*) AS n')->groupBy('hasil')->pluck('n', 'hasil');

        if ($baris->isEmpty()) {
            return [Lampu::Hijau, 'Tidak ada webhook gagal dalam 7 hari terakhir.'];
        }

        return [Lampu::Kuning, sprintf('%d webhook gagal diproses dan %d bertanda tangan tidak sah dalam 7 hari terakhir.',
            (int) ($baris['galat'] ?? 0), (int) ($baris['ditolak_signature'] ?? 0))];
    }
}
