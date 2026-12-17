<?php

namespace App\Api;

use App\Agent\Actor;
use App\Models\User;
use App\Support\AksesUnit;

/**
 * Registri skop token (SPEC §13.4, `config/nuqth_skop.php`, D-120).
 *
 * Izin efektif token = izin pemilik ∩ izin yang dibuka skop. Token tidak pernah melebihi pemiliknya,
 * dan pemilik Super Admin pun hanya mendapat izin yang dibuka skop (tanpa wildcard).
 */
final class Skop
{
    /** @return array<string, array{label: string, grup: string, izin: list<string>, sensitif: bool}> */
    public static function semua(): array
    {
        /** @var array<string, array{label: string, grup: string, izin: list<string>, sensitif: bool}> */
        return config('nuqth_skop', []);
    }

    /** @return list<string> */
    public static function kode(): array
    {
        return array_keys(self::semua());
    }

    public static function ada(string $skop): bool
    {
        return array_key_exists($skop, self::semua());
    }

    public static function sensitif(string $skop): bool
    {
        return (bool) (self::semua()[$skop]['sensitif'] ?? false);
    }

    public static function label(string $skop): string
    {
        return self::semua()[$skop]['label'] ?? $skop;
    }

    /** @return array<string, string> pilihan form: kode => "kode — label" per grup */
    public static function pilihan(): array
    {
        $hasil = [];
        foreach (self::semua() as $kode => $s) {
            $hasil[$kode] = "{$kode} — {$s['label']}".($s['sensitif'] ? ' (sensitif)' : '');
        }

        return $hasil;
    }

    /**
     * Izin yang dibuka sekumpulan skop.
     *
     * @param  iterable<mixed>  $skop
     * @return list<string>
     */
    public static function izinDibuka(iterable $skop): array
    {
        $izin = [];
        foreach ($skop as $s) {
            foreach (self::semua()[(string) $s]['izin'] ?? [] as $i) {
                $izin[$i] = true;
            }
        }

        return array_keys($izin);
    }

    /**
     * @param  iterable<mixed>  $skop
     * @return list<string>
     */
    public static function izinEfektif(User $pemilik, iterable $skop): array
    {
        $pemegang = Actor::fromUser($pemilik);
        $efektif = array_values(array_filter(self::izinDibuka($skop), fn (string $i): bool => $pemegang->can($i)));

        if ($pemegang->can(AksesUnit::IZIN_SEMUA)) {
            $efektif[] = AksesUnit::IZIN_SEMUA;
        }

        return $efektif;
    }
}
