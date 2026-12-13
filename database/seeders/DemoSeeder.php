<?php

namespace Database\Seeders;

use App\Actions\Sistem\UbahPengaturan;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Data dummy untuk pengembangan (SPEC §18). Fase 0: akun admin demo + identitas pondok demo.
 * Data dummy lengkap (unit, santri, kelas, dst.) ditambahkan per fase.
 */
class DemoSeeder extends Seeder
{
    public function run(ActionRunner $runner): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder tidak boleh dijalankan di production.');
        }

        $this->call(ProductionSeeder::class);

        $email = (string) config('nuqth.demo.admin_email');

        User::query()->updateOrCreate(['email' => $email], [
            'name' => 'Admin Demo',
            'password' => (string) config('nuqth.demo.admin_password'),
            'status' => User::STATUS_AKTIF,
            'email_verified_at' => now(),
        ]);

        // Lewat ActionRunner agar tercatat di audit log (kanal "system").
        $runner->run(app(UbahPengaturan::class), Actor::system(), [
            'values' => [
                'pondok' => [
                    'nama' => 'Pondok Pesantren Darul Nuqth (Demo)',
                    'tagline' => 'Mencetak generasi berilmu dan berakhlak',
                    'kota_ttd' => 'Ponorogo',
                ],
            ],
        ]);

        $this->command->info("Akun admin demo: {$email} (sandi dari DEMO_ADMIN_PASSWORD di .env)");
    }
}
