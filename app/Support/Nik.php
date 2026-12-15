<?php

namespace App\Support;

/**
 * NIK (dan nomor rahasia sejenis) disimpan terenkripsi; pencarian/unik memakai hash HMAC (D-023).
 * NIK lengkap tidak pernah dikembalikan di ActionResult, audit, API, maupun MCP.
 */
final class Nik
{
    public const POLA = '/^\d{16}$/';

    /** Buang spasi/titik/strip; string kosong → null. */
    public static function normalkan(mixed $nik): ?string
    {
        if (! is_scalar($nik)) {
            return null;
        }

        $nik = preg_replace('/[\s.\-]/', '', (string) $nik) ?? '';

        return $nik === '' ? null : $nik;
    }

    /** Hash HMAC-SHA256 dengan kunci turunan APP_KEY (indeks buta). */
    public static function hash(?string $nik): ?string
    {
        $nik = self::normalkan($nik);

        if ($nik === null) {
            return null;
        }

        return hash_hmac('sha256', $nik, self::kunci());
    }

    /** 3201234567890001 → ************0001 */
    public static function samarkan(?string $nomor, int $terlihat = 4): ?string
    {
        if ($nomor === null || $nomor === '') {
            return $nomor;
        }

        $panjang = mb_strlen($nomor);

        if ($panjang <= $terlihat) {
            return str_repeat('*', $panjang);
        }

        return str_repeat('*', $panjang - $terlihat).mb_substr($nomor, -$terlihat);
    }

    private static function kunci(): string
    {
        $appKey = (string) config('app.key');

        if (str_starts_with($appKey, 'base64:')) {
            $appKey = (string) base64_decode(substr($appKey, 7), true);
        }

        return hash_hmac('sha256', 'nuqth.nik-index.v1', $appKey);
    }
}
