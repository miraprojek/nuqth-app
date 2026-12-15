<?php

namespace App\Support\Keuangan;

use Illuminate\Support\Facades\DB;

/**
 * Nomor dokumen keuangan berurutan per awalan, mis. `KW-202612-0001` (SPEC §7.6).
 * Dipanggil di dalam transaksi DB: baris nomor terakhir dikunci agar dua posting serentak tidak bentrok.
 */
final class Penomoran
{
    public static function berikut(string $tabel, string $awalan, int $panjang = 4, string $kolom = 'nomor'): string
    {
        return self::blok($tabel, $awalan, 1, $panjang, $kolom)[0];
    }

    /**
     * Sejumlah nomor berurutan sekaligus (penerbitan massal).
     *
     * @return list<string>
     */
    public static function blok(string $tabel, string $awalan, int $jumlah, int $panjang = 4, string $kolom = 'nomor'): array
    {
        $terakhir = DB::table($tabel)->where($kolom, 'like', $awalan.'%')->lockForUpdate()->max($kolom);
        $mulai = is_string($terakhir) ? ((int) substr($terakhir, strlen($awalan))) + 1 : 1;

        $hasil = [];

        for ($i = 0; $i < $jumlah; $i++) {
            $hasil[] = $awalan.str_pad((string) ($mulai + $i), $panjang, '0', STR_PAD_LEFT);
        }

        return $hasil;
    }
}
