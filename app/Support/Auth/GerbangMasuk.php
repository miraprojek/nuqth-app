<?php

namespace App\Support\Auth;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;

/**
 * Titik akhir semua jalur masuk (sandi, kode email, Google, sidik jari/wajah — Tahap 12A, D-132/D-133).
 *
 * Aturan keras: akun yang mengaktifkan TOTP SELALU melewati langkah kode aplikasi autentikator, apa pun jalurnya.
 * Jalur selain sandi menitipkan akun di sesi (`tunda`) lalu halaman masuk meminta kode TOTP sebelum `selesaikan`.
 */
final class GerbangMasuk
{
    private const KUNCI_TUNDA = 'nq_masuk_tertunda';

    private const DETIK_TUNDA = 300;

    /** Akun boleh masuk: aktif dan berhak atas panel staf atau portal santri/wali. */
    public static function boleh(User $user): bool
    {
        return $user->isActive() && ($user->canAccessPanel(Filament::getPanel('admin')) || $user->can('portal.akses'));
    }

    /**
     * Jalur non-sandi berhasil membuktikan pemilik akun. Kembalikan URL tujuan: halaman masuk (langkah TOTP)
     * bila akun ber-2FA, selain itu langsung masuk.
     */
    public static function lanjutkan(User $user, string $via): string
    {
        if ($user->hasAppAuthentication()) {
            session()->put(self::KUNCI_TUNDA, ['id' => $user->getKey(), 'via' => $via, 'sampai' => now()->addSeconds(self::DETIK_TUNDA)->getTimestamp(), 'sandi' => hash('sha256', (string) $user->getAuthPassword())]);

            return Filament::getLoginUrl();
        }

        return self::selesaikan($user, $via);
    }

    /** Akun yang menunggu langkah TOTP (masih sah, belum kedaluwarsa, sandi tidak berubah). */
    public static function tertunda(): ?User
    {
        $data = session()->get(self::KUNCI_TUNDA);

        if (! is_array($data) || ($data['sampai'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        $user = User::query()->find($data['id'] ?? null);

        return $user instanceof User && self::boleh($user) && hash_equals((string) ($data['sandi'] ?? ''), hash('sha256', (string) $user->getAuthPassword()))
            ? $user : null;
    }

    public static function viaTertunda(): string
    {
        return (string) (session()->get(self::KUNCI_TUNDA)['via'] ?? 'sandi');
    }

    public static function batalkanTunda(): void
    {
        session()->forget(self::KUNCI_TUNDA);
    }

    /** Masuk sungguhan: hanya dipanggil setelah semua faktor terpenuhi. */
    public static function selesaikan(User $user, string $via, bool $ingat = false): string
    {
        abort_unless(self::boleh($user), 403);

        self::batalkanTunda();
        request()->attributes->set('nq_masuk_via', $via);
        Auth::guard('web')->login($user, $ingat);
        session()->regenerate();

        return self::tujuan($user);
    }

    /** Staf → tujuan tersimpan atau /admin; santri/wali → hanya tujuan di dalam /portal, selain itu /portal. */
    public static function tujuan(User $user): string
    {
        $tujuan = (string) session()->pull('url.intended', '');

        if ($user->canAccessPanel(Filament::getPanel('admin'))) {
            return $tujuan !== '' ? $tujuan : Filament::getPanel('admin')->getUrl();
        }

        $portal = route('portal');

        return $tujuan === $portal || str_starts_with($tujuan, $portal.'/') || str_starts_with($tujuan, $portal.'?') ? $tujuan : $portal;
    }
}
