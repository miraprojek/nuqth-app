<?php

namespace App\Integrations\Ai;

use Illuminate\Support\Facades\Cache;

/**
 * Pemutus sirkuit per penyedia (SPEC §10.4): rate limit → istirahat ±3 menit; kuota habis / kunci ditolak → 1 jam;
 * galat lain 3× beruntun → 5 menit. Penyedia yang beristirahat dilewati, rantai beralih ke cadangan.
 */
final class PemutusSirkuit
{
    public function terbuka(string $kode): bool
    {
        return Cache::has("ai-sirkuit:{$kode}");
    }

    public function sampai(string $kode): ?int
    {
        $v = Cache::get("ai-sirkuit:{$kode}");

        return is_int($v) ? $v : null;
    }

    public function berhasil(string $kode): void
    {
        Cache::forget("ai-sirkuit-gagal:{$kode}");
    }

    public function gagal(string $kode, ?string $galat): void
    {
        $atur = (array) config('nuqth_ai.istirahat');
        $detik = match ($galat) {
            HasilPenyedia::RATE_LIMIT => (int) ($atur['rate_limit_detik'] ?? 180),
            HasilPenyedia::KUOTA, HasilPenyedia::KUNCI => (int) ($atur['kuota_habis_detik'] ?? 3600),
            default => null,
        };

        if ($detik === null) {
            $n = (int) Cache::get("ai-sirkuit-gagal:{$kode}", 0) + 1;
            Cache::put("ai-sirkuit-gagal:{$kode}", $n, now()->addMinutes(10));

            if ($n < (int) ($atur['gagal_beruntun'] ?? 3)) {
                return;
            }

            $detik = (int) ($atur['gagal_detik'] ?? 300);
        }

        Cache::forget("ai-sirkuit-gagal:{$kode}");
        Cache::put("ai-sirkuit:{$kode}", now()->addSeconds($detik)->getTimestamp(), now()->addSeconds($detik));
    }

    public function pulihkan(string $kode): void
    {
        Cache::forget("ai-sirkuit:{$kode}");
        Cache::forget("ai-sirkuit-gagal:{$kode}");
    }
}
