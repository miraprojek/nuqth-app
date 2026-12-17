<?php

namespace App\Support\Publik;

/**
 * URL aset Portal Publik tanpa bergantung APP_URL (D-117): path `images/...` = berkas di folder `public/`
 * (aset demo/fallback lokal yang ikut repo), selain itu = disk `public` lewat tautan `/storage`.
 * Tidak pernah menghasilkan URL eksternal.
 */
final class AsetPublik
{
    public static function url(string $path): string
    {
        $path = ltrim($path, '/');

        if (str_starts_with($path, 'images/')) {
            return '/'.$path;
        }

        return '/storage/'.$path;
    }

    /** Aset demo/fallback lokal: public/images/publik/demo/<nama>. */
    public static function demo(string $nama): string
    {
        return '/images/publik/demo/'.ltrim($nama, '/');
    }
}
