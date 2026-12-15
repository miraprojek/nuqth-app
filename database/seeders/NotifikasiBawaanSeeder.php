<?php

namespace Database\Seeders;

use App\Models\NotifikasiJenis;
use App\Support\Notifikasi\JenisBawaan;
use App\Support\Notifikasi\Notifikasi;
use Illuminate\Database\Seeder;

/**
 * 18 konfigurasi notifikasi bawaan (SPEC §10.3, D-096). Idempoten: jenis yang sudah ada (berdasarkan kode) tidak
 * ditimpa, agar templat/kanal yang sudah disesuaikan pondok tetap.
 */
class NotifikasiBawaanSeeder extends Seeder
{
    public function run(): void
    {
        foreach (JenisBawaan::kode() as $kode) {
            NotifikasiJenis::query()->firstOrCreate(['kode' => $kode], Notifikasi::atributBawaan($kode));
        }
    }
}
