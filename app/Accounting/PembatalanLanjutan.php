<?php

namespace App\Accounting;

use App\Agent\ActorContext;
use App\Enums\StatusDokumen;
use App\Enums\StatusKoperasi;
use App\Models\AsetTetap;
use App\Models\BosRealisasi;
use App\Models\BuktiPotong;
use App\Models\Donasi;
use App\Models\GajiPeriode;
use App\Models\Jurnal;
use App\Models\KoperasiPo;
use App\Models\KoperasiPoItem;
use App\Models\KoperasiShu;
use App\Models\KoperasiTerima;
use App\Models\Outlet;
use App\Models\Penjualan;
use App\Models\Penyusutan;
use App\Models\PinjamanAngsuran;
use App\Models\PinjamanPegawai;
use App\Models\RewardPegawai;
use App\Models\SaldoSantriMutasi;
use App\Models\StokMutasi;
use App\Models\TabunganMutasi;
use App\Models\TabunganRekening;
use App\Models\TitipanMutasi;
use App\Models\TopupRequest;
use App\Models\Utang;
use App\Models\UtangPembayaran;
use App\Support\Keuangan\SaldoPegawai;
use App\Support\Keuangan\SaldoSantri;
use App\Support\Koperasi\DokumenKoperasi;
use App\Support\Koperasi\Persediaan;
use App\Support\Koperasi\ShiftKasir;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pembatalan (void) subjek Fase 7 — aturan sama dengan Pembatalan (D-075): tidak ada edit, yang ada jurnal pembalik
 * setelah disetujui pejabat lain, lalu subledger (saldo titipan/tabungan/koperasi, stok, utang, pinjaman) disusun ulang.
 */
final class PembatalanLanjutan
{
    /** tipe → [kelas model, label] */
    public const SUBJEK = [
        'titipan_mutasi' => [TitipanMutasi::class, 'pengembalian titipan'],
        'donasi' => [Donasi::class, 'donasi'],
        'tabungan_mutasi' => [TabunganMutasi::class, 'mutasi tabungan'],
        'penjualan' => [Penjualan::class, 'penjualan koperasi'],
        'topup_request' => [TopupRequest::class, 'top-up saldo'],
        'utang' => [Utang::class, 'utang usaha'],
        'utang_pembayaran' => [UtangPembayaran::class, 'pembayaran utang'],
        'koperasi_terima' => [KoperasiTerima::class, 'penerimaan barang'],
        'koperasi_shu' => [KoperasiShu::class, 'SHU koperasi'],
        'reward_pegawai' => [RewardPegawai::class, 'reward pegawai'],
        'pinjaman_pegawai' => [PinjamanPegawai::class, 'pinjaman pegawai'],
        'aset_tetap' => [AsetTetap::class, 'perolehan aset'],
        'bos_realisasi' => [BosRealisasi::class, 'realisasi BOS'],
        'gaji_periode' => [GajiPeriode::class, 'penggajian'],
    ];

    public function __construct(private readonly JurnalPoster $poster) {}

    public static function dikenal(string $tipe): bool
    {
        return isset(self::SUBJEK[$tipe]);
    }

    public function muat(string $tipe, int $id): Model
    {
        /** @var class-string<Model> $kelas */
        $kelas = self::SUBJEK[$tipe][0];

        return $kelas::query()->withoutGlobalScopes()->findOrFail($id);
    }

    /**
     * @return array{ringkasan: string, nominal: int, unit_id: int|null, dampak: list<string>}
     *
     * @throws ValidationException
     */
    public function periksa(string $tipe, Model $m): array
    {
        $tolak = fn (string $pesan) => throw ValidationException::withMessages(['subjek_id' => $pesan]);
        $jurnalId = $m->getAttribute('jurnal_id');
        $status = $m->getAttribute('status');
        $statusNilai = $status instanceof \BackedEnum ? (string) $status->value : (string) $status;

        if ($jurnalId === null || in_array($statusNilai, ['batal', 'ditolak', 'dibatalkan'], true)) {
            $tolak('Transaksi ini belum diposting atau sudah dibatalkan.');
        }

        $attr = fn (string $k): mixed => array_key_exists($k, $m->getAttributes()) ? $m->getAttribute($k) : null;
        $nominal = (int) ($attr('jumlah') ?? $attr('total') ?? $attr('harga_perolehan') ?? $attr('total_bruto') ?? 0);
        $dampak = ['Jurnal '.self::SUBJEK[$tipe][1].' dibalik '.Rupiah::format($nominal).'.'];
        $ringkasan = 'Batalkan '.self::SUBJEK[$tipe][1].' '.($attr('nomor') ?? $attr('kode') ?? '#'.$m->getKey());
        $unitId = $attr('unit_id');

        if ($m instanceof TitipanMutasi) {
            if ($m->jenis !== Titipan::KEMBALI) {
                $tolak('Mutasi titipan masuk/pakai dibatalkan lewat pembayarannya.');
            }
            $dampak[] = 'Saldo titipan '.istilah('santri').' bertambah kembali '.Rupiah::format(abs($m->jumlah)).'.';
            $nominal = abs($m->jumlah);
        } elseif ($m instanceof TabunganMutasi) {
            $rek = TabunganRekening::query()->withoutGlobalScopes()->findOrFail($m->tabungan_rekening_id);
            $unitId = $rek->unit_id;

            if ($m->jenis === 'setor' && $rek->saldo < $m->jumlah) {
                $tolak('Saldo tabungan tidak cukup untuk membatalkan setoran ini (sudah ditarik).');
            }
            $dampak[] = 'Saldo tabungan '.($m->jenis === 'setor' ? 'berkurang ' : 'bertambah ').Rupiah::format($m->jumlah).'.';
        } elseif ($m instanceof Penjualan) {
            $dampak[] = $m->metode === 'tunai' ? 'Kas outlet berkurang '.Rupiah::format($m->total).'.' : Penjualan::labelMetode($m->metode).' dikembalikan '.Rupiah::format($m->total).'.';
            if ($m->metode === 'tunai' && $m->shift_id !== null) {
                $dampak[] = 'Uang pengembalian keluar dari laci shift yang sedang terbuka saat pembatalan disetujui.';
            }
            if (StokMutasi::query()->where('referensi_type', 'penjualan')->where('referensi_id', $m->id)->exists()) {
                $dampak[] = 'Stok barang dikembalikan.';
            }
        } elseif ($m instanceof TopupRequest) {
            if ($m->status !== StatusDokumen::Diverifikasi) {
                $tolak('Top-up belum diverifikasi.');
            }
            if (SaldoSantri::saldo($m->santri_id) < $m->jumlah) {
                $tolak('Saldo koperasi '.istilah('santri').' sudah terpakai; top-up tidak dapat dibatalkan.');
            }
            $dampak[] = 'Saldo koperasi berkurang '.Rupiah::format($m->jumlah).'.';
        } elseif ($m instanceof Utang) {
            if ($m->terbayar > 0) {
                $tolak('Utang sudah dibayar sebagian; batalkan pembayarannya dahulu.');
            }
            if (AsetTetap::query()->withoutGlobalScopes()->where('jurnal_id', $m->jurnal_id)->exists()) {
                $tolak('Utang ini berasal dari pembelian aset; batalkan perolehan asetnya.');
            }
            if (KoperasiTerima::query()->withoutGlobalScopes()->where('utang_id', $m->id)->exists()) {
                $tolak('Utang ini berasal dari penerimaan barang koperasi; batalkan penerimaannya di Pesanan Barang.');
            }
        } elseif ($m instanceof KoperasiTerima) {
            if ($m->utang !== null && $m->utang->terbayar > 0) {
                $tolak("Utang {$m->utang->nomor} dari penerimaan ini sudah dibayar; batalkan pembayarannya dahulu.");
            }
            foreach ($m->item()->with('produk')->get() as $i) {
                if ($i->produk->stok < $i->qty || $i->produk->nilai_stok < $i->nilai) {
                    $tolak("Stok {$i->produk->nama} tinggal {$i->produk->stok}; barang dari penerimaan ini sudah terjual atau terpakai.");
                }
            }
            $dampak[] = 'Stok barang berkurang sesuai penerimaan, dan sisa pesanan terbuka kembali.';
            if ($m->utang !== null) {
                $dampak[] = "Utang vendor {$m->utang->nomor} ikut dibatalkan.";
            }
        } elseif ($m instanceof RewardPegawai) {
            foreach ($m->item()->with('pegawai.user')->get() as $i) {
                if (SaldoPegawai::saldo($i->pegawai_id) < $i->jumlah) {
                    $tolak("Saldo {$i->pegawai->nama()} sudah terpakai; reward tidak dapat dibatalkan.");
                }
            }
            $dampak[] = 'Saldo setiap penerima berkurang sebesar rewardnya.';
        } elseif ($m instanceof KoperasiShu) {
            if (SaldoPegawai::sisaInsentif($m) < $m->alokasi['insentif']['nominal']) {
                $tolak('Insentif SHU ini sudah dipakai atau diajukan sebagai reward; batalkan atau tolak rewardnya dahulu.');
            }
            $dampak[] = 'Penetapan aset neto dikembalikan, kode QR dokumennya dicabut, dan SHU tahun '.$m->tahun.' bisa disusun ulang.';
        } elseif ($m instanceof UtangPembayaran) {
            $dampak[] = 'Sisa utang bertambah '.Rupiah::format($m->jumlah).'.';
            $unitId = Utang::query()->withoutGlobalScopes()->whereKey($m->utang_id)->value('unit_id');
        } elseif ($m instanceof PinjamanPegawai) {
            if ($m->terbayar > 0) {
                $tolak('Pinjaman sudah diangsur; tidak dapat dibatalkan.');
            }
        } elseif ($m instanceof AsetTetap) {
            if (Penyusutan::query()->where('aset_tetap_id', $m->id)->exists()) {
                $tolak('Aset sudah disusutkan; tidak dapat dibatalkan. Gunakan jurnal umum untuk pelepasan aset.');
            }
            if ($m->jurnal_id === null) {
                $tolak('Aset saldo awal tidak memiliki jurnal; koreksi lewat saldo awal.');
            }
            $utangAset = Utang::query()->withoutGlobalScopes()->where('jurnal_id', $m->jurnal_id)->first();
            if ($utangAset !== null && $utangAset->terbayar > 0) {
                $tolak("Utang pembelian aset {$utangAset->nomor} sudah dibayar; batalkan pembayarannya dahulu.");
            }
            if ($utangAset !== null) {
                $dampak[] = "Utang vendor {$utangAset->nomor} ikut dibatalkan.";
            }
        } elseif ($m instanceof GajiPeriode) {
            if ($m->status !== StatusDokumen::Diposting) {
                $tolak('Hanya penggajian yang terposting dan belum dibayar yang dapat dibatalkan.');
            }
            $dampak[] = 'Angsuran pinjaman & bukti potong PPh 21 periode ini ikut dibatalkan.';
            $nominal = $m->total_bruto;
        }

        $dampak[] = 'Jurnal pembalik bertanggal asal bila periodenya masih terbuka, atau hari ini bila sudah ditutup.';

        return ['ringkasan' => $ringkasan, 'nominal' => $nominal, 'unit_id' => is_numeric($unitId) ? (int) $unitId : null, 'dampak' => $dampak];
    }

    /**
     * @return list<string> nomor jurnal pembalik
     *
     * @throws ValidationException
     */
    public function laksanakan(string $tipe, int $id, string $alasan): array
    {
        $m = $this->muat($tipe, $id);

        // Urutan kunci sama dengan kasir dan penerimaan: outlet dulu.
        $outlet = $m instanceof Penjualan ? ShiftKasir::kunciOutlet($m->outlet_id) : ($m instanceof KoperasiTerima ? ShiftKasir::kunciOutlet($m->po->outlet_id) : null);

        $m->newQuery()->withoutGlobalScopes()->whereKey($m->getKey())->lockForUpdate()->first();
        $m->refresh();
        $this->periksa($tipe, $m);

        $nomor = [$this->poster->balik(Jurnal::query()->withoutGlobalScopes()->findOrFail((int) $m->getAttribute('jurnal_id')), $alasan)->nomor];
        $hariIni = Carbon::today()->toDateString();

        if ($m instanceof TabunganMutasi) {
            $rek = TabunganRekening::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($m->tabungan_rekening_id);
            $rek->forceFill(['saldo' => $rek->saldo + ($m->jenis === 'setor' ? -$m->jumlah : $m->jumlah)])->save();
        } elseif ($m instanceof Penjualan) {
            $this->batalPenjualan($m, $hariIni);
        } elseif ($m instanceof KoperasiTerima && $outlet !== null) {
            $this->batalTerima($m, $outlet, $hariIni);
        } elseif ($m instanceof RewardPegawai) {
            $item = $m->item()->orderBy('pegawai_id')->get();
            SaldoPegawai::kunci($item->pluck('pegawai_id')->all());

            foreach ($item as $i) {
                SaldoPegawai::mutasi($i->pegawai_id, $hariIni, 'batal', -$i->jumlah, 'reward_pegawai', $m->id, null);
            }
        } elseif ($m instanceof KoperasiShu) {
            DokumenKoperasi::cabut('shu', $m, $alasan, ActorContext::current()?->userId);
            $m->forceFill(['kunci' => null]);
        } elseif ($m instanceof TopupRequest) {
            SaldoSantri::mutasi($m->santri_id, $m->unit_id, $hariIni, 'batal', -$m->jumlah, 'topup_request', $m->id, null);
            $m->forceFill(['status' => StatusDokumen::Batal])->save();

            return $nomor;
        } elseif ($m instanceof UtangPembayaran) {
            $utang = Utang::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($m->utang_id);
            $utang->forceFill(['terbayar' => $utang->terbayar - $m->jumlah])->save();
            $utang->forceFill(['status' => $utang->terbayar > 0 ? StatusDokumen::Sebagian : StatusDokumen::Belum])->save();
            BuktiPotong::query()->where('sumber_type', 'utang_pembayaran')->where('sumber_id', $m->id)->update(['status' => 'batal']);
        } elseif ($m instanceof GajiPeriode) {
            $this->batalGaji($m);
        } elseif ($m instanceof AsetTetap) {
            Utang::query()->withoutGlobalScopes()->where('jurnal_id', $m->jurnal_id)->update(['status' => StatusDokumen::Batal->value]);
        }

        $m->forceFill(['status' => $m instanceof Donasi || $m instanceof Penjualan || $m instanceof Utang || $m instanceof PinjamanPegawai || $m instanceof GajiPeriode || $m instanceof AsetTetap
            ? StatusDokumen::Batal : 'batal'])->save();

        return $nomor;
    }

    /**
     * @throws ValidationException
     */
    private function batalPenjualan(Penjualan $p, string $tanggal): void
    {
        // Uang kembali keluar dari laci yang sedang terbuka, bukan dari shift yang angkanya sudah beku (D-206).
        if ($p->metode === 'tunai') {
            $shift = ShiftKasir::terbuka($p->outlet_id);

            if ($shift === null && $p->shift_id !== null) {
                throw ValidationException::withMessages(['id' => "Shift penjualan {$p->nomor} sudah ditutup. Buka shift kasir di outlet ini dulu supaya uang pengembaliannya tercatat."]);
            }

            $p->forceFill(['batal_shift_id' => $shift?->id]);
        }

        // Dari mutasi stoknya (bukan HPP > 0), supaya barang berharga pokok nol ikut kembali.
        $keluar = StokMutasi::query()->where('referensi_type', 'penjualan')->where('referensi_id', $p->id)->where('jenis', 'penjualan')->get();
        $produk = Persediaan::kunci($keluar->pluck('produk_id')->all());

        foreach ($keluar as $k) {
            Persediaan::masuk($produk->get($k->produk_id) ?? throw new \LogicException("Produk {$k->produk_id} tidak ditemukan."), -$k->qty, -$k->nilai, 'batal', $tanggal,
                ['referensi_type' => 'penjualan', 'referensi_id' => $p->id, 'keterangan' => "Batal {$p->nomor}"]);
        }

        if ($p->metode === 'saldo' && $p->santri_id !== null) {
            $unitId = (int) SaldoSantriMutasi::query()->withoutGlobalScopes()->where('referensi_type', 'penjualan')->where('referensi_id', $p->id)->value('unit_id');
            SaldoSantri::mutasi($p->santri_id, $unitId, $tanggal, 'batal', $p->total, 'penjualan', $p->id, null);
        }

        if ($p->metode === 'saldo_pegawai' && $p->pegawai_id !== null) {
            SaldoPegawai::kunci([$p->pegawai_id]);
            SaldoPegawai::mutasi($p->pegawai_id, $tanggal, 'batal', $p->total, 'penjualan', $p->id, null);
        }
    }

    /**
     * @throws ValidationException
     */
    private function batalTerima(KoperasiTerima $t, Outlet $outlet, string $tanggal): void
    {
        if ($t->utang_id === null && DB::table('jurnal_baris')->where('jurnal_id', $t->jurnal_id)->where('kredit', '>', 0)->where('akun_id', $outlet->akun_kas_id)->exists()) {
            ShiftKasir::pastikanBukanLaci($outlet, $outlet->akun_kas_id, 'id');
        }

        $po = KoperasiPo::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($t->koperasi_po_id);
        $item = $t->item()->get();
        $produk = Persediaan::kunci($item->pluck('produk_id')->all());

        foreach ($item as $i) {
            Persediaan::keluar($produk->get($i->produk_id) ?? throw new \LogicException("Produk {$i->produk_id} tidak ditemukan."), $i->qty, 'batal', $tanggal,
                ['referensi_type' => 'koperasi_terima', 'referensi_id' => $t->id, 'keterangan' => "Batal {$t->nomor}"], $i->nilai);
            KoperasiPoItem::query()->whereKey($i->koperasi_po_item_id)->decrement('qty_terima', $i->qty);
        }

        if ($po->status !== StatusKoperasi::Ditutup) {
            $po->forceFill(['status' => $po->item()->where('qty_terima', '>', 0)->exists() ? StatusKoperasi::Sebagian : StatusKoperasi::Dipesan])->save();
        }

        if ($t->utang_id !== null) {
            Utang::query()->withoutGlobalScopes()->whereKey($t->utang_id)->update(['status' => StatusDokumen::Batal->value]);
        }
    }

    private function batalGaji(GajiPeriode $g): void
    {
        $slipIds = $g->slip()->pluck('id');

        foreach (PinjamanAngsuran::query()->whereIn('gaji_slip_id', $slipIds)->where('status', 'aktif')->get() as $a) {
            $pinjaman = PinjamanPegawai::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($a->pinjaman_pegawai_id);
            $pinjaman->forceFill(['terbayar' => $pinjaman->terbayar - $a->jumlah, 'status' => StatusDokumen::Aktif])->save();
            $a->forceFill(['status' => 'batal'])->save();
        }

        BuktiPotong::query()->where('sumber_type', 'gaji_slip')->whereIn('sumber_id', $slipIds)->update(['status' => 'batal']);
    }
}
