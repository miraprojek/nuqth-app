<?php

use App\Support\Settings;

if (! function_exists('istilah')) {
    /**
     * Istilah yang dapat diatur pondok, mis. istilah('santri') → "Santri" atau "Siswa".
     * Kunci: santri, ustadz, mudir, wali (SPEC §2 prinsip 6).
     */
    function istilah(string $key): string
    {
        return app(Settings::class)->istilah($key);
    }
}

if (! function_exists('pengaturan')) {
    /**
     * Baca satu pengaturan pondok, mis. pengaturan('pondok.nama').
     */
    function pengaturan(string $key, mixed $default = null): mixed
    {
        return app(Settings::class)->get($key, $default);
    }
}
