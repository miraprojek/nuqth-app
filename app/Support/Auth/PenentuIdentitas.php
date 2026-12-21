<?php

namespace App\Support\Auth;

use App\Models\Pegawai;
use App\Models\Santri;
use App\Models\User;
use App\Models\Wali;
use App\Support\Telepon;
use Illuminate\Support\Str;

/**
 * Satu kolom masuk untuk semua peran (Tahap 12A, D-132): Email, No. HP (E.164), NISN santri, atau NIP pegawai
 * (= NIY lalu NUPTK; tanpa kolom baru). Mengembalikan akun aktif maupun nonaktif: pemanggil yang menolak dengan
 * pesan generik agar keberadaan akun tidak bocor.
 */
final class PenentuIdentitas
{
    public static function cari(?string $identitas): ?User
    {
        $identitas = trim((string) $identitas);

        if ($identitas === '' || mb_strlen($identitas) > 150) {
            return null;
        }

        if (str_contains($identitas, '@')) {
            return User::query()->where('email', Str::lower($identitas))->first();
        }

        $angka = preg_replace('/\s+/', '', $identitas) ?? '';

        if (preg_match('/^\d{10}$/', $angka) === 1 && ($santri = Santri::query()->withoutGlobalScope('unit')->where('nisn', $angka)->whereNotNull('user_id')->first())) {
            return User::query()->find($santri->user_id);
        }

        foreach (['niy', 'nuptk'] as $kolom) {
            $pegawai = Pegawai::query()->withoutGlobalScope('unit')->where($kolom, $angka)->whereNotNull('user_id')->first();
            if ($pegawai instanceof Pegawai) {
                return User::query()->find($pegawai->user_id);
            }
        }

        $hp = Telepon::normalisasi($identitas);

        if ($hp === null || preg_match(Telepon::POLA, $hp) !== 1) {
            return null;
        }

        $user = User::query()->where('phone', $hp)->first();
        if ($user instanceof User) {
            return $user;
        }

        $wali = Wali::query()->where('phone', $hp)->whereNotNull('user_id')->first();

        return $wali instanceof Wali ? User::query()->find($wali->user_id) : null;
    }

    /** Kunci pembatas/audit: identitas di-hash, tidak pernah disimpan mentah. */
    public static function sidik(?string $identitas): string
    {
        return hash_hmac('sha256', Str::lower(trim((string) $identitas)), (string) config('app.key'));
    }
}
