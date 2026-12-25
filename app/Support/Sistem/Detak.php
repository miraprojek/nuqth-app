<?php

namespace App\Support\Sistem;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/** Tanda hidup penjadwal dan pekerja antrean di cache, dibaca `pondok:periksa` (D-241). */
final class Detak
{
    public const PENJADWAL = 'penjadwal';

    public const ANTREAN = 'antrean';

    public static function catat(string $nama): void
    {
        Cache::put("sistem.detak.{$nama}", now()->getTimestamp(), now()->addDay());
    }

    public static function terakhir(string $nama): ?Carbon
    {
        $waktu = Cache::get("sistem.detak.{$nama}");

        return is_numeric($waktu) ? Carbon::createFromTimestamp((int) $waktu, config('app.timezone')) : null;
    }
}
