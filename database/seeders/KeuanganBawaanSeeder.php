<?php

namespace Database\Seeders;

use App\Accounting\CoaBawaan;
use App\Models\Akun;
use Illuminate\Database\Seeder;

/**
 * COA bawaan ISAK 35 (SPEC §18). Idempoten: akun yang sudah ada (berdasarkan kode) tidak ditimpa,
 * agar nama/kustomisasi pondok tetap; hanya akun baru yang ditambahkan.
 */
class KeuanganBawaanSeeder extends Seeder
{
    public function run(): void
    {
        $id = Akun::withTrashed()->pluck('id', 'kode')->all();

        foreach (CoaBawaan::daftar() as $a) {
            if (isset($id[$a['kode']])) {
                continue;
            }

            $akun = Akun::query()->create([
                'kode' => $a['kode'],
                'nama' => $a['nama'],
                'tipe' => $a['tipe'],
                'normal_balance' => $a['normal'] ?? $a['tipe']->normalBawaan(),
                'parent_id' => $a['induk'] !== null ? ($id[$a['induk']] ?? null) : null,
                'is_header' => $a['header'] ?? false,
                'is_kas_bank' => isset($a['kas']),
                'jenis_kas' => $a['kas'] ?? null,
                'kelompok_arus_kas' => isset($a['kas']) ? null : ($a['arus'] ?? $a['tipe']->arusKasBawaan()),
                'kode_sistem' => Akun::query()->where('kode_sistem', $a['sistem'] ?? '')->exists() ? null : ($a['sistem'] ?? null),
                'is_aktif' => true,
            ]);

            $id[$a['kode']] = $akun->id;
        }
    }
}
