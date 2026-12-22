<?php

namespace App\Support;

/**
 * Nomor HP disimpan dalam format E.164 tanpa "+" (SPEC §15), mis. 6281234567890.
 */
final class Telepon
{
    public const POLA = '/^62\d{8,13}$/';

    /** 0812-3456-7890 / +62 812 3456 7890 / 812... → 6281234567890. Kosong → null. */
    public static function normalisasi(mixed $nomor): ?string
    {
        if (! is_string($nomor) || trim($nomor) === '') {
            return null;
        }

        $digit = preg_replace('/\D+/', '', $nomor) ?? '';

        return match (true) {
            $digit === '' => null,
            str_starts_with($digit, '62') => $digit,
            str_starts_with($digit, '0') => '62'.substr($digit, 1),
            str_starts_with($digit, '8') => '62'.$digit,
            default => $digit,
        };
    }

    /** Tampilan di dokumen cetak: 6281234567890 → 081234567890; nomor lain (mis. telepon kantor) apa adanya. */
    public static function tampil(?string $nomor): ?string
    {
        $nomor = trim((string) $nomor);

        return $nomor === '' ? null : (string) preg_replace('/^\+?62(?=\d{8,})/', '0', $nomor);
    }

    /**
     * Untuk prepare() Action: kosong → null, berisi angka → dinormalisasi,
     * selain itu dikembalikan apa adanya agar validasi menolaknya.
     */
    public static function untukValidasi(mixed $nomor): mixed
    {
        if ($nomor === null || (is_string($nomor) && trim($nomor) === '')) {
            return null;
        }

        return self::normalisasi($nomor) ?? $nomor;
    }
}
