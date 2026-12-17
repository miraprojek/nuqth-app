<?php

namespace App\Integrations\Ai;

use App\Models\AiPemakaian;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Kuota & batas laju AiGateway (D-128): kuota harian per pengguna per fitur (`ai.kuota_<fitur>_harian`),
 * anggaran bulanan global (estimasi rupiah, `ai.anggaran_bulanan`), batas per menit per pengguna, dan batas serentak.
 */
final class KuotaAi
{
    /** Status penahan atau null bila boleh lanjut. */
    public function periksa(PermintaanAi $p): ?string
    {
        if ($p->userId !== null && $this->sisaHarian($p->fitur, $p->userId) === 0) {
            return 'kuota';
        }

        $anggaran = (int) pengaturan('ai.anggaran_bulanan', 0);

        if ($anggaran > 0 && $this->biayaBulanIni() >= $anggaran) {
            return 'kuota';
        }

        $batas = max(1, (int) pengaturan('ai.batas_per_menit', 10));
        $kunci = 'ai-laju:'.($p->userId ?? 't'.($p->agentTokenId ?? 0));

        if ($p->userId !== null && RateLimiter::tooManyAttempts($kunci, $batas)) {
            return 'batas_laju';
        }

        RateLimiter::hit($kunci, 60);

        return null;
    }

    public function batasHarian(string $fitur): int
    {
        return max(0, (int) pengaturan("ai.kuota_{$fitur}_harian", 0));
    }

    /** Sisa pertanyaan hari ini; null = tanpa batas. */
    public function sisaHarian(string $fitur, int $userId): ?int
    {
        $batas = $this->batasHarian($fitur);

        if ($batas === 0) {
            return null;
        }

        return max(0, $batas - $this->terpakaiHariIni($fitur, $userId));
    }

    public function terpakaiHariIni(string $fitur, int $userId): int
    {
        return AiPemakaian::query()->where('fitur', $fitur)->where('user_id', $userId)
            ->where('created_at', '>=', now()->startOfDay())->whereIn('status', AiPemakaian::DIHITUNG)->count();
    }

    public function biayaBulanIni(): int
    {
        return (int) AiPemakaian::query()->where('created_at', '>=', now()->startOfMonth())->sum('biaya');
    }

    /** Slot serentak sederhana (penghitung cache, kedaluwarsa 60 detik bila proses mati). */
    public function ambilSlot(): bool
    {
        $maks = max(1, (int) config('nuqth_ai.batas_serentak', 4));
        Cache::add('ai-serentak', 0, 60);

        if ((int) Cache::increment('ai-serentak') > $maks) {
            Cache::decrement('ai-serentak');

            return false;
        }

        return true;
    }

    public function lepasSlot(): void
    {
        if ((int) Cache::get('ai-serentak', 0) > 0) {
            Cache::decrement('ai-serentak');
        }
    }
}
