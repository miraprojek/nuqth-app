<?php

namespace Database\Seeders;

use App\Models\FeatureFlag;
use App\Models\Setting;
use App\Models\Yayasan;
use App\Support\FeatureFlags;
use App\Support\Settings;
use Illuminate\Database\Seeder;

/**
 * Data bawaan yang aman untuk produksi (SPEC §18): pengaturan, modul, peran & izin, baris yayasan.
 * Fase 5 menambah referensi mushaf (6.236 ayat) & bawaan pembinaan; Fase 6 menambah COA ISAK 35.
 *
 * Idempoten dan tidak menimpa kustomisasi pondok (D-016): izin bawaan hanya diberikan
 * untuk peran yang baru dibuat atau izin yang baru terdaftar.
 */
class ProductionSeeder extends Seeder
{
    public function run(Settings $settings, FeatureFlags $features): void
    {
        foreach ((array) config('nuqth.settings', []) as $key => $value) {
            Setting::query()->firstOrCreate(['key' => $key], ['value' => $value]);
        }

        foreach ($features->modules() as $key => $module) {
            FeatureFlag::query()->firstOrCreate(
                ['key' => $key, 'unit_id' => null],
                ['enabled' => $module['default']],
            );
        }

        $this->call([PeranSeeder::class, MushafSeeder::class, PembinaanBawaanSeeder::class, KeuanganBawaanSeeder::class, KepegawaianBawaanSeeder::class, NotifikasiBawaanSeeder::class, PotensiMasterSeeder::class]);

        Yayasan::current();

        $settings->flush();
        $features->flush();
    }
}
