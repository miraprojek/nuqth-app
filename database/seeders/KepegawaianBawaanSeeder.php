<?php

namespace Database\Seeders;

use App\Models\Akun;
use App\Models\CutiJenis;
use App\Models\GajiKomponen;
use Illuminate\Database\Seeder;

/**
 * Komponen gaji & jenis cuti bawaan (D-084). Idempoten: data yang sudah ada (berdasarkan kode) tidak ditimpa,
 * agar nominal/nama yang sudah disesuaikan pondok tetap.
 */
class KepegawaianBawaanSeeder extends Seeder
{
    public function run(): void
    {
        $utangPajak = Akun::query()->where('kode_sistem', 'utang_pajak')->value('id');

        $komponen = [
            ['kode' => 'GAPOK', 'nama' => 'Gaji pokok', 'jenis' => 'pendapatan', 'hitung' => 'tetap', 'kena_pajak' => true, 'urutan' => 10],
            ['kode' => 'TUNJ_JABATAN', 'nama' => 'Tunjangan jabatan', 'jenis' => 'pendapatan', 'hitung' => 'tetap', 'kena_pajak' => true, 'urutan' => 20],
            ['kode' => 'TRANSPORT', 'nama' => 'Uang transport (per hadir)', 'jenis' => 'pendapatan', 'hitung' => 'per_hadir', 'kena_pajak' => true, 'urutan' => 30],
            ['kode' => 'PPH21', 'nama' => 'PPh 21', 'jenis' => 'potongan', 'hitung' => 'persen', 'kena_pajak' => false, 'urutan' => 90, 'akun_id' => $utangPajak],
        ];

        foreach ($komponen as $k) {
            GajiKomponen::query()->withTrashed()->firstOrCreate(['kode' => $k['kode']], $k + ['is_aktif' => true]);
        }

        $cuti = [
            ['kode' => 'TAHUNAN', 'nama' => 'Cuti tahunan', 'kuota_tahunan' => 12, 'potong_saldo' => true],
            ['kode' => 'SAKIT', 'nama' => 'Cuti sakit (dengan surat dokter)', 'kuota_tahunan' => 0, 'potong_saldo' => false],
            ['kode' => 'PENTING', 'nama' => 'Cuti alasan penting', 'kuota_tahunan' => 3, 'potong_saldo' => true],
            ['kode' => 'MELAHIRKAN', 'nama' => 'Cuti melahirkan', 'kuota_tahunan' => 0, 'potong_saldo' => false],
        ];

        foreach ($cuti as $c) {
            CutiJenis::query()->withTrashed()->firstOrCreate(['kode' => $c['kode']], $c + ['is_aktif' => true]);
        }
    }
}
