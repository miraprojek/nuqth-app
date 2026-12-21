<?php

namespace App\Support\Cbt;

use App\Enums\StatusUjian;
use App\Models\Ujian;
use Illuminate\Support\Carbon;

/**
 * Token ujian 6 karakter yang berganti tiap interval (docs/referensi/cbt-an-naba.md §7.3, §11): HMAC-SHA256
 * dari id jadwal + nomor jendela waktu. Tidak disimpan. Token jendela sebelumnya masih diterima.
 */
final class TokenCbt
{
    /** 32 huruf/angka tanpa yang mirip (I, O, 0, 1): 5 bit per karakter, tanpa bias. */
    private const ALFABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** Token tersedia sejak 30 menit sebelum sesi pertama. */
    private const AWAL_MENIT = 30;

    public static function pada(int $ujianId, int $intervalMenit, Carbon $pada, int $mundur = 0): string
    {
        $jendela = intdiv($pada->getTimestamp(), max(5, $intervalMenit) * 60) - $mundur;
        $sidik = hash_hmac('sha256', "cbt-token|{$ujianId}:{$jendela}", (string) config('app.key'), true);
        $token = '';

        for ($i = 0; $i < 6; $i++) {
            $token .= self::ALFABET[ord($sidik[$i]) % 32];
        }

        return $token;
    }

    public static function tersedia(Ujian $ujian, ?Carbon $pada = null): bool
    {
        $pada ??= now();

        return $ujian->status === StatusUjian::Terbit && $ujian->pakai_token && $ujian->mulai !== null && $ujian->selesai !== null
            && $pada->gte($ujian->mulai->copy()->subMinutes(self::AWAL_MENIT)) && $pada->lte($ujian->selesai);
    }

    /** @return array{token: string, sisa: int}|null token sekarang + detik sampai berganti; null di luar masa berlaku */
    public static function kini(Ujian $ujian, ?Carbon $pada = null): ?array
    {
        $pada ??= now();
        $panjang = max(5, $ujian->token_interval_menit) * 60;

        return self::tersedia($ujian, $pada) ? ['token' => self::pada($ujian->id, $ujian->token_interval_menit, $pada), 'sisa' => $panjang - $pada->getTimestamp() % $panjang] : null;
    }

    public static function cocok(Ujian $ujian, ?string $token, ?Carbon $pada = null): bool
    {
        $pada ??= now();
        $token = strtoupper(trim((string) $token));

        return self::tersedia($ujian, $pada)
            && (hash_equals(self::pada($ujian->id, $ujian->token_interval_menit, $pada), $token) || hash_equals(self::pada($ujian->id, $ujian->token_interval_menit, $pada, 1), $token));
    }
}
