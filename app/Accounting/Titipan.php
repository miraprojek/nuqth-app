<?php

namespace App\Accounting;

use App\Accounting\PostingRules\TitipanDikembalikan;
use App\Enums\MetodeBayar;
use App\Models\Pembayaran;
use App\Models\Santri;
use App\Models\TitipanMutasi;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saldo titipan (lebih bayar) santri — D-082. Saldo = Σ mutasi aktif (masuk +, pakai/kembali −) dan selalu sama
 * dengan saldo akun Titipan Santri per santri di buku besar (diperiksa Papan Kendali).
 *
 * - masuk  : kelebihan pembayaran (PencatatPembayaran) → K Titipan Santri.
 * - pakai  : dialokasikan ke tagihan terbuka → pembayaran bermetode `titipan` (D Titipan / K Piutang).
 * - kembali: dikembalikan tunai/transfer ke wali → D Titipan / K Kas.
 */
final class Titipan
{
    public const MASUK = 'masuk';

    public const PAKAI = 'pakai';

    public const KEMBALI = 'kembali';

    public function __construct(
        private readonly PencatatPembayaran $kasir,
        private readonly JurnalPoster $poster,
    ) {}

    public static function saldo(int $santriId): int
    {
        return (int) TitipanMutasi::query()->withoutGlobalScopes(['unit'])
            ->where('santri_id', $santriId)->where('status', 'aktif')->sum('jumlah');
    }

    /**
     * Pakai saldo titipan untuk tagihan terbuka (FIFO jatuh tempo). Jumlah null = sebanyak mungkin.
     *
     * @throws ValidationException
     */
    public function pakai(Santri $santri, string $tanggal, ?int $jumlah = null): Pembayaran
    {
        Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->whereKey($santri->id)->lockForUpdate()->first();
        $saldo = self::saldo($santri->id);
        $sisaTagihan = (int) DB::table('tagihan')->where('santri_id', $santri->id)->whereIn('status', ['belum', 'sebagian'])->whereNull('deleted_at')
            ->sum(DB::raw('jumlah - diskon - terbayar'));
        $jumlah ??= min($saldo, $sisaTagihan);

        if ($jumlah <= 0 || $saldo <= 0) {
            throw ValidationException::withMessages(['jumlah' => $saldo <= 0 ? 'Saldo titipan kosong.' : 'Tidak ada tagihan terbuka untuk dibayar dengan titipan.']);
        }

        if ($jumlah > $saldo) {
            throw ValidationException::withMessages(['jumlah' => 'Jumlah melebihi saldo titipan ('.Rupiah::format($saldo).').']);
        }

        $pembayaran = $this->kasir->catat($santri, $tanggal, MetodeBayar::Titipan, PetaAkun::muat()->id(PetaAkun::TITIPAN_SANTRI), $jumlah, 0, null, 'Dibayar dari saldo titipan');

        TitipanMutasi::query()->create([
            'santri_id' => $santri->id, 'unit_id' => $santri->unit_id, 'tanggal' => $tanggal, 'jenis' => self::PAKAI,
            'jumlah' => -$jumlah, 'pembayaran_id' => $pembayaran->id, 'status' => 'aktif', 'jurnal_id' => $pembayaran->jurnal_id,
            'keterangan' => "Dipakai untuk {$pembayaran->nomor}",
        ]);

        return $pembayaran;
    }

    /**
     * Kembalikan saldo titipan ke wali.
     *
     * @throws ValidationException
     */
    public function kembalikan(Santri $santri, string $tanggal, int $jumlah, int $akunKasId, string $keterangan): TitipanMutasi
    {
        Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->whereKey($santri->id)->lockForUpdate()->first();
        $saldo = self::saldo($santri->id);

        if ($jumlah > $saldo) {
            throw ValidationException::withMessages(['jumlah' => 'Jumlah melebihi saldo titipan ('.Rupiah::format($saldo).').']);
        }

        $mutasi = TitipanMutasi::query()->create([
            'santri_id' => $santri->id, 'unit_id' => $santri->unit_id, 'tanggal' => $tanggal, 'jenis' => self::KEMBALI,
            'jumlah' => -$jumlah, 'akun_kas_id' => $akunKasId, 'status' => 'aktif', 'keterangan' => $keterangan,
        ]);

        $jurnal = $this->poster->posting(TitipanDikembalikan::entri(PetaAkun::muat(), $tanggal, $santri->unit_id, $akunKasId, $jumlah,
            "Pengembalian titipan {$santri->nama} — {$keterangan}", $mutasi->id, $santri->id));
        $mutasi->forceFill(['jurnal_id' => $jurnal->id])->save();

        return $mutasi;
    }

    /**
     * Pembatalan pembayaran: titipan yang lahir dari pembayaran itu harus belum terpakai.
     *
     * @throws ValidationException
     */
    public static function periksaBatal(Pembayaran $p): void
    {
        if ($p->titipan > 0 && self::saldo($p->santri_id) < $p->titipan) {
            throw ValidationException::withMessages(['subjek_id' => "Kelebihan bayar {$p->nomor} (".Rupiah::format($p->titipan).') sudah terpakai/dikembalikan. Batalkan pemakaiannya dahulu.']);
        }
    }

    /** Setelah pembayaran dibatalkan: mutasi titipan miliknya ikut batal. */
    public static function batalkanUntuk(Pembayaran $p): void
    {
        TitipanMutasi::query()->withoutGlobalScopes(['unit'])->where('pembayaran_id', $p->id)->where('status', 'aktif')->update(['status' => 'batal']);
    }
}
