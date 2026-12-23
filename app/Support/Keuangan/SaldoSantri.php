<?php

namespace App\Support\Keuangan;

use App\Models\BatasBelanja;
use App\Models\Penjualan;
use App\Models\SaldoSantriMutasi;
use Illuminate\Validation\ValidationException;

/**
 * Saldo belanja koperasi santri (D-088): saldo = mutasi terakhir (`saldo_setelah`), selalu ditulis di bawah kunci
 * baris santri. Batas belanja harian: khusus santri (tabel batas_belanja) atau bawaan pengaturan koperasi.
 */
final class SaldoSantri
{
    public static function saldo(int $santriId): int
    {
        return (int) (SaldoSantriMutasi::query()->withoutGlobalScopes()->where('santri_id', $santriId)->orderByDesc('id')->value('saldo_setelah') ?? 0);
    }

    /**
     * Catat mutasi bertanda (+ masuk, − keluar). Pemanggil wajib mengunci baris santri lebih dulu.
     *
     * @throws ValidationException
     */
    public static function mutasi(int $santriId, int $unitId, string $tanggal, string $jenis, int $jumlah, ?string $refType, ?int $refId, ?int $jurnalId): SaldoSantriMutasi
    {
        $setelah = self::saldo($santriId) + $jumlah;

        if ($setelah < 0) {
            throw ValidationException::withMessages(['santri_id' => 'Saldo tidak cukup.']);
        }

        return SaldoSantriMutasi::query()->create([
            'santri_id' => $santriId, 'unit_id' => $unitId, 'tanggal' => $tanggal, 'jenis' => $jenis, 'jumlah' => $jumlah,
            'saldo_setelah' => $setelah, 'referensi_type' => $refType, 'referensi_id' => $refId, 'jurnal_id' => $jurnalId,
        ]);
    }

    /** Batas belanja harian yang berlaku (rupiah): angka terkecil dari batas pondok dan batas wali; 0 = tanpa batas. */
    public static function batasHarian(int $santriId): int
    {
        $b = BatasBelanja::query()->where('santri_id', $santriId)->first(['batas_harian', 'batas_wali']);
        $pondok = self::batasPondok($b);

        return match (true) {
            $b?->batas_wali === null => $pondok,
            $pondok === 0 => $b->batas_wali,
            default => min($pondok, $b->batas_wali),
        };
    }

    /** Batas dari pondok: khusus santri atau bawaan pengaturan; 0 = tanpa batas. */
    public static function batasPondok(?BatasBelanja $b): int
    {
        return $b->batas_harian ?? max(0, (int) pengaturan('koperasi.batas_belanja_harian', 50000));
    }

    public static function belanjaHariIni(int $santriId, string $tanggal): int
    {
        // Lintas outlet: cakupan unit kasir tidak boleh menyembunyikan belanja di outlet unit lain.
        return (int) Penjualan::query()->withoutGlobalScopes(['unit'])->where('santri_id', $santriId)->whereDate('tanggal', $tanggal)->where('status', 'selesai')->sum('total');
    }

    /** Sisa batas hari ini; null = tanpa batas. */
    public static function sisaBatas(int $santriId, string $tanggal): ?int
    {
        $batas = self::batasHarian($santriId);

        return $batas === 0 ? null : max(0, $batas - self::belanjaHariIni($santriId, $tanggal));
    }
}
