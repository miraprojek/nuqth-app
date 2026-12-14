<?php

namespace Database\Seeders;

use App\Models\AmbangPoin;
use App\Models\BtqLevel;
use App\Models\KategoriPoin;
use Illuminate\Database\Seeder;

/**
 * Data bawaan Pembinaan (Fase 5) yang aman untuk produksi: jilid BTQ, kategori poin pelanggaran/prestasi, ambang
 * tindakan disiplin. Berlaku semua unit (unit_id null). Hanya dibuat bila tabel masih kosong (kustomisasi
 * pondok tidak tertimpa, D-016).
 */
class PembinaanBawaanSeeder extends Seeder
{
    public function run(): void
    {
        if (! BtqLevel::query()->withoutGlobalScopes(['unit', 'kelas'])->withTrashed()->exists()) {
            foreach (BtqLevel::BAWAAN as $level) {
                BtqLevel::query()->create([...$level, 'unit_id' => null, 'is_aktif' => true]);
            }
        }

        if (! KategoriPoin::query()->withoutGlobalScopes(['unit', 'kelas'])->withTrashed()->exists()) {
            foreach (KategoriPoin::BAWAAN as $kategori) {
                KategoriPoin::query()->create([...$kategori, 'unit_id' => null, 'is_aktif' => true]);
            }
        }

        if (! AmbangPoin::query()->withoutGlobalScopes(['unit', 'kelas'])->withTrashed()->exists()) {
            foreach (AmbangPoin::BAWAAN as $ambang) {
                AmbangPoin::query()->create([...$ambang, 'unit_id' => null, 'is_aktif' => true]);
            }
        }
    }
}
