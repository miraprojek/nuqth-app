<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;

/**
 * Pergantian sesi untuk "masuk sebagai" (SPEC §6.1). Pemeriksaan & audit ada di
 * Action Akun\MasukSebagai / Akun\AkhiriMasukSebagai; kelas ini hanya mengurus sesi web.
 */
final class PengalihSesi
{
    public const KUNCI = 'masuk_sebagai.asal_id';

    public static function masukSebagai(User $admin, User $target): void
    {
        session()->put(self::KUNCI, $admin->id);
        self::login($target);
    }

    public static function sedangAktif(): bool
    {
        return session()->has(self::KUNCI);
    }

    public static function asal(): ?User
    {
        $id = session()->get(self::KUNCI);

        return is_numeric($id) ? User::query()->find((int) $id) : null;
    }

    /** Kembali ke akun asal. Null bila tidak sedang "masuk sebagai". */
    public static function kembali(): ?User
    {
        $asal = self::asal();

        if ($asal === null) {
            session()->forget(self::KUNCI);

            return null;
        }

        self::login($asal);
        session()->forget(self::KUNCI);

        return $asal;
    }

    private static function login(User $user): void
    {
        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');
        $guard->login($user);

        // Agar middleware AuthenticateSession tidak mengeluarkan sesi karena hash sandi berbeda.
        session()->put('password_hash_web', $guard->hashPasswordForCookie($user->getAuthPassword()));
    }
}
