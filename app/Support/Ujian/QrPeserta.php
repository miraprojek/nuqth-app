<?php

namespace App\Support\Ujian;

use App\Models\UjianEventPeserta;
use Illuminate\Support\Str;

/**
 * Token QR kartu peserta (Tahap 12C-1, D-145): `<24 acak>.<HMAC>` tanpa data pribadi. Tanda tangan ditolak tanpa
 * menyentuh basis data; mengganti `qr_acak` membuat kartu lama tidak berlaku. QR = identitas, bukan kredensial masuk.
 */
final class QrPeserta
{
    public static function acakBaru(): string
    {
        return Str::random(24);
    }

    public static function token(UjianEventPeserta $peserta): string
    {
        return $peserta->qr_acak.'.'.self::tandaTangan($peserta->qr_acak);
    }

    public static function url(UjianEventPeserta $peserta): string
    {
        return route('verifikasi.ujian', ['token' => self::token($peserta)]);
    }

    /** Terima token mentah atau URL verifikasi (hasil pindai kamera). */
    public static function cari(string $isi): ?UjianEventPeserta
    {
        $token = Str::afterLast(trim($isi), '/');

        if (preg_match('/^([A-Za-z0-9]{24})\.([a-f0-9]{24})$/', $token, $m) !== 1 || ! hash_equals(self::tandaTangan($m[1]), $m[2])) {
            return null;
        }

        return UjianEventPeserta::query()->with(['event', 'santri', 'kelas', 'ruang'])->where('qr_acak', $m[1])->first();
    }

    private static function tandaTangan(string $acak): string
    {
        return substr(hash_hmac('sha256', "ujian-peserta|{$acak}", (string) config('app.key')), 0, 24);
    }
}
