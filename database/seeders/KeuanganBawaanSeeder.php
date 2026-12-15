<?php

namespace Database\Seeders;

use App\Accounting\CoaBawaan;
use App\Models\Akun;
use Illuminate\Database\Seeder;

/**
 * COA bawaan ISAK 35 (SPEC §18). Idempoten: akun yang sudah ada (berdasarkan kode) tidak ditimpa,
 * agar nama/kustomisasi pondok tetap; hanya akun baru yang ditambahkan. Akun lama yang belum bertanda
 * kode sistem (mis. Utang Gaji dari Fase 6) diberi kode sistemnya bila kode itu belum dipakai akun lain.
 */
class KeuanganBawaanSeeder extends Seeder
{
    public function run(): void
    {
        $id = Akun::withTrashed()->pluck('id', 'kode')->all();

        foreach (CoaBawaan::daftar() as $a) {
            $sistem = $a['sistem'] ?? null;
            $sistemTerpakai = $sistem !== null && Akun::withTrashed()->where('kode_sistem', $sistem)->exists();

            if (isset($id[$a['kode']])) {
                if ($sistem !== null && ! $sistemTerpakai) {
                    Akun::withTrashed()->whereKey($id[$a['kode']])->whereNull('kode_sistem')->update(['kode_sistem' => $sistem]);
                }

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
                'kode_sistem' => $sistemTerpakai ? null : $sistem,
                'is_aktif' => true,
            ]);

            $id[$a['kode']] = $akun->id;
        }
    }
}
