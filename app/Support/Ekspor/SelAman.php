<?php

namespace App\Support\Ekspor;

/**
 * Pengaman formula injection untuk ekspor Excel/CSV: teks berawalan `= + - @` (atau tab/CR) diberi `'`.
 * openspout mengubah teks berawalan `=` menjadi rumus, jadi setiap sel berisi teks pengguna wajib lewat sini.
 */
final class SelAman
{
    public static function sel(mixed $nilai): mixed
    {
        return is_string($nilai) && preg_match('/^[=+\-@\t\r]/', $nilai) === 1 ? "'".$nilai : $nilai;
    }

    /**
     * @param  array<int|string, mixed>  $baris
     * @return list<mixed>
     */
    public static function baris(array $baris): array
    {
        return array_values(array_map(self::sel(...), $baris));
    }
}
