<?php

namespace App\Accounting;

use App\Enums\StatusDokumen;
use App\Models\AsetTetap;
use App\Models\BosRealisasi;
use App\Models\BuktiPotong;
use App\Models\Donasi;
use App\Models\GajiPeriode;
use App\Models\Jurnal;
use App\Models\Penjualan;
use App\Models\Penyusutan;
use App\Models\PinjamanAngsuran;
use App\Models\PinjamanPegawai;
use App\Models\SaldoSantriMutasi;
use App\Models\StokMutasi;
use App\Models\TabunganMutasi;
use App\Models\TabunganRekening;
use App\Models\TitipanMutasi;
use App\Models\TopupRequest;
use App\Models\Utang;
use App\Models\UtangPembayaran;
use App\Support\Keuangan\SaldoSantri;
use App\Support\Koperasi\Persediaan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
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
        $statusNilai = $status instanceof StatusDokumen ? $status->value : (string) $status;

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
            $dampak[] = $m->metode === 'saldo' ? 'Saldo '.istilah('santri').' dikembalikan '.Rupiah::format($m->total).'.' : 'Kas outlet berkurang '.Rupiah::format($m->total).'.';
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

    private function batalPenjualan(Penjualan $p, string $tanggal): void
    {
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
