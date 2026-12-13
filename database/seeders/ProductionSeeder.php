<?php

namespace Database\Seeders;

use App\Models\FeatureFlag;
use App\Models\Setting;
use App\Support\FeatureFlags;
use App\Support\Settings;
use Illuminate\Database\Seeder;

/**
 * Data bawaan yang aman untuk produksi (SPEC §18): pengaturan & modul default.
 * Fase berikutnya menambah COA, peran, izin, dan data mushaf.
 *
 * Hanya mengisi baris yang belum ada — tidak menimpa pengaturan pondok.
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

        $settings->flush();
        $features->flush();
    }
}
