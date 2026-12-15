<?php

namespace App\Support\Notifikasi;

use Illuminate\Support\Carbon;

/**
 * Jam tenang (SPEC §10.2, bawaan 21:00–05:00): pesan prioritas normal ke WA/push/email ditunda sampai jam tenang
 * berakhir. Hanya prioritas tinggi (UKS dirujuk RS / dijemput wali) yang menembus. Rentang boleh melewati tengah malam.
 */
final class JamTenang
{
    public static function berlaku(?Carbon $waktu = null): bool
    {
        $waktu ??= now();
        [$mulai, $selesai] = self::rentang();
        $jam = $waktu->format('H:i');

        if ($mulai === $selesai) {
            return false;
        }

        return $mulai < $selesai
            ? $jam >= $mulai && $jam < $selesai
            : $jam >= $mulai || $jam < $selesai;
    }

    /** Waktu jam tenang berakhir berikutnya setelah $waktu. */
    public static function berakhir(?Carbon $waktu = null): Carbon
    {
        $waktu ??= now();
        [, $selesai] = self::rentang();
        [$h, $m] = array_map('intval', explode(':', $selesai));
        $akhir = $waktu->copy()->setTime($h, $m);

        return $akhir->lessThanOrEqualTo($waktu) ? $akhir->addDay() : $akhir;
    }

    /** @return array{0: string, 1: string} */
    private static function rentang(): array
    {
        $pola = '/^\d{2}:\d{2}$/';
        $mulai = (string) pengaturan('notifikasi.jam_tenang_mulai', '21:00');
        $selesai = (string) pengaturan('notifikasi.jam_tenang_selesai', '05:00');

        return [preg_match($pola, $mulai) ? $mulai : '21:00', preg_match($pola, $selesai) ? $selesai : '05:00'];
    }
}
