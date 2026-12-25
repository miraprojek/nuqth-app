<?php

namespace App\Support\Skala;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Penjaga uji skala (D-245): data massal dan pengukuran hanya boleh berjalan di basis data `nuqth_bench` dengan
 * folder storage sendiri, supaya data dan berkas `nuqth_dev` tidak pernah tersentuh. Dipanggil sebelum kueri pertama.
 */
final class PenjagaSkala
{
    public const BASIS_DATA = 'nuqth_bench';

    /** @throws RuntimeException */
    public static function pastikan(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Uji skala tidak boleh dijalankan di production.');
        }

        $nama = DB::connection()->getDatabaseName();

        if ($nama !== self::BASIS_DATA) {
            throw new RuntimeException('Uji skala hanya boleh berjalan di basis data '.self::BASIS_DATA.", bukan {$nama}. Atur DB_DATABASE=".self::BASIS_DATA.' untuk proses ini.');
        }

        // DemoSeeder menulis berkas bernomor id; di folder yang sama ia bisa menimpa berkas milik nuqth_dev.
        if (realpath(storage_path()) === realpath(base_path('storage'))) {
            throw new RuntimeException('Uji skala memerlukan folder storage terpisah. Atur LARAVEL_STORAGE_PATH untuk proses ini (lihat docs/PERFORMA.md).');
        }
    }
}
