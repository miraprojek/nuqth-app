<?php

namespace App\Support\Koperasi;

use App\Models\BatasBelanja;
use App\Models\PegawaiBelanja;
use App\Support\Settings;
use Illuminate\Support\Facades\Hash;

/**
 * PIN belanja 6 digit untuk pembayaran saldo santri (D-209) dan saldo pegawai (D-217). Hanya hash yang disimpan. Salah berturut-turut mengunci
 * pembayaran saldo sementara. Dipanggil di dalam transaksi DB, sebelum tulisan lain.
 */
final class PinBelanja
{
    public const MAKS_SALAH = 5;

    public const KUNCI_MENIT = 15;

    /** Null = boleh lanjut; teks = alasan penolakan. Hitungan salah langsung ditulis, jadi pemanggil tidak boleh melempar exception. */
    public static function periksa(int $santriId, ?string $pin): ?string
    {
        $b = BatasBelanja::query()->where('santri_id', $santriId)->lockForUpdate()->first();

        if ($b?->pin_hash === null) {
            return app(Settings::class)->get('koperasi.wajib_pin')
                ? istilah('santri').' ini belum punya PIN belanja. '.istilah('wali').' mengaturnya di Portal, atau minta bendahara/admin unit membuatkan PIN.'
                : null;
        }

        return self::uji($b, $pin, istilah('santri'));
    }

    /** Sama dengan `periksa()`, tetapi PIN pegawai selalu wajib. */
    public static function periksaPegawai(int $pegawaiId, ?string $pin): ?string
    {
        $b = PegawaiBelanja::query()->where('pegawai_id', $pegawaiId)->lockForUpdate()->first();

        return $b?->pin_hash === null ? 'Pegawai ini belum punya PIN belanja. Pasang dulu di halaman Saldo Saya.' : self::uji($b, $pin, 'pegawai');
    }

    private static function uji(BatasBelanja|PegawaiBelanja $b, ?string $pin, string $pemilik): ?string
    {
        if ($b->pin_terkunci_hingga?->isFuture()) {
            return self::pesanTerkunci($b);
        }

        if ($pin === null || $pin === '') {
            return "Masukkan PIN belanja {$pemilik}.";
        }

        if (Hash::check($pin, (string) $b->pin_hash)) {
            if ($b->pin_gagal > 0 || $b->pin_terkunci_hingga !== null) {
                $b->forceFill(['pin_gagal' => 0, 'pin_terkunci_hingga' => null])->save();
            }

            return null;
        }

        // Kunci yang sudah lewat memulai hitungan baru.
        $gagal = ($b->pin_terkunci_hingga === null ? $b->pin_gagal : 0) + 1;
        $b->forceFill(['pin_gagal' => $gagal, 'pin_terkunci_hingga' => $gagal >= self::MAKS_SALAH ? now()->addMinutes(self::KUNCI_MENIT) : null])->save();

        return $gagal >= self::MAKS_SALAH ? self::pesanTerkunci($b) : 'PIN belanja salah. Sisa percobaan '.(self::MAKS_SALAH - $gagal).' kali.';
    }

    /** @return 'belum'|'aktif'|'terkunci' */
    public static function status(BatasBelanja|PegawaiBelanja|null $b): string
    {
        return match (true) {
            $b?->pin_hash === null => 'belum',
            (bool) $b->pin_terkunci_hingga?->isFuture() => 'terkunci',
            default => 'aktif',
        };
    }

    /** Pasang PIN baru, atau hapus bila null; hitungan salah dan kunci ikut bersih. */
    public static function pasang(BatasBelanja|PegawaiBelanja $b, ?string $pin, ?int $userId): BatasBelanja|PegawaiBelanja
    {
        $b->forceFill(['pin_hash' => $pin === null ? null : Hash::make($pin), 'pin_gagal' => 0, 'pin_terkunci_hingga' => null,
            'pin_diubah_at' => now(), 'pin_diubah_oleh' => $userId])->save();

        return $b;
    }

    private static function pesanTerkunci(BatasBelanja|PegawaiBelanja $b): string
    {
        return 'Pembayaran saldo terkunci sampai pukul '.$b->pin_terkunci_hingga?->format('H.i').' karena PIN salah '.self::MAKS_SALAH.' kali.';
    }
}
