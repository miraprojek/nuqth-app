<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * ProductionSeeder selalu; DemoSeeder hanya di luar production (SPEC §18).
     */
    public function run(): void
    {
        $this->call(ProductionSeeder::class);

        if (! app()->isProduction()) {
            $this->call(DemoSeeder::class);
        }
    }
}
