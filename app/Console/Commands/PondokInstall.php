<?php

namespace App\Console\Commands;

use App\Actions\Akun\BuatAkun;
use App\Actions\Organisasi\BuatUnit;
use App\Actions\Organisasi\UbahYayasan;
use App\Actions\Sistem\UbahPengaturan;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Enums\Jenjang;
use App\Models\Unit;
use App\Models\User;
use App\Models\Yayasan;
use App\Support\Peran;
use App\Support\Settings;
use Database\Seeders\ProductionSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * Pemasangan pertama (D-244): tabel, data bawaan (peran, COA, pengaturan), identitas, unit pertama, dan Super Admin.
 * Aman dijalankan ulang: yang sudah ada dilewati dan tidak pernah ditimpa.
 */
final class PondokInstall extends Command
{
    protected $signature = 'pondok:install
        {--nama= : Nama pondok}
        {--yayasan= : Nama yayasan}
        {--alamat= : Alamat pondok}
        {--unit-kode= : Kode unit pertama, mis. SMP}
        {--unit-nama= : Nama unit pertama}
        {--unit-jenjang= : Jenjang unit pertama}
        {--admin-nama= : Nama Super Admin}
        {--admin-email= : Email Super Admin}';

    protected $description = 'Pasang aplikasi pertama kali (sandi Super Admin dari env NUQTH_ADMIN_PASSWORD, atau dibuat acak)';

    public function handle(ActionRunner $runner, Settings $settings): int
    {
        if (blank(config('app.key'))) {
            $this->error('APP_KEY kosong. Jalankan php artisan key:generate dulu.');

            return self::FAILURE;
        }

        if ($this->call('migrate', ['--force' => true]) !== self::SUCCESS || $this->call('db:seed', ['--class' => ProductionSeeder::class, '--force' => true]) !== self::SUCCESS) {
            return self::FAILURE;
        }

        $identitas = $settings->get('pondok.nama') === config('nuqth.settings')['pondok.nama'] ? [
            'nama' => $this->isian('nama', 'Nama pondok'),
            'alamat' => $this->isian('alamat', 'Alamat pondok', wajib: false),
        ] : null;
        $yayasan = blank(Yayasan::current()->nama) ? $this->isian('yayasan', 'Nama yayasan', wajib: false) : null;
        $unit = Unit::query()->withoutGlobalScopes()->doesntExist() ? [
            'kode' => $this->isian('unit-kode', 'Kode unit pertama'),
            'nama' => $this->isian('unit-nama', 'Nama unit pertama'),
            'jenjang' => $this->option('unit-jenjang') ?? ($this->input->isInteractive()
                ? select('Jenjang unit pertama', collect(Jenjang::cases())->mapWithKeys(fn (Jenjang $j): array => [$j->value => $j->getLabel()])->all()) : null),
        ] : null;
        $admin = User::role(Peran::SUPER_ADMIN)->doesntExist() ? [
            'name' => $this->isian('admin-nama', 'Nama Super Admin'),
            'email' => $this->isian('admin-email', 'Email Super Admin'),
        ] : null;

        // getenv, bukan config: sandi tidak boleh ikut tersimpan di config:cache.
        $dariEnv = (string) getenv('NUQTH_ADMIN_PASSWORD');
        $sandi = $dariEnv !== '' ? $dariEnv : Str::password(16, symbols: false);
        $sistem = Actor::system();

        try {
            // Satu transaksi: isian yang salah tidak meninggalkan pemasangan setengah jadi.
            DB::transaction(function () use ($runner, $sistem, $identitas, $yayasan, $unit, $admin, $sandi): void {
                if ($identitas !== null) {
                    $runner->run(app(UbahPengaturan::class), $sistem, ['values' => ['pondok' => $identitas]]);
                }

                if (filled($yayasan)) {
                    $runner->run(app(UbahYayasan::class), $sistem, ['nama' => $yayasan]);
                }

                if ($unit !== null) {
                    $runner->run(app(BuatUnit::class), $sistem, $unit);
                }

                if ($admin !== null) {
                    $runner->run(app(BuatAkun::class), $sistem, [...$admin, 'password' => $sandi, 'roles' => [Peran::SUPER_ADMIN], 'units' => [], 'wajib_ganti_sandi' => true]);
                }
            });
        } catch (ValidationException $e) {
            $settings->flush();

            foreach ($e->errors() as $kolom => $pesan) {
                $this->error("{$kolom}: ".implode(' ', $pesan));
            }

            $this->line('Belum ada identitas, unit, atau akun yang disimpan. Perbaiki isian lalu jalankan lagi.');

            return self::FAILURE;
        }

        if (! file_exists(public_path('storage'))) {
            $this->call('storage:link');
        }

        $this->line('Identitas: '.($identitas === null ? 'sudah ada, dilewati.' : 'disimpan.'));
        $this->line('Unit pertama: '.($unit === null ? 'sudah ada, dilewati.' : 'dibuat.'));
        $this->line('Super Admin: '.($admin === null ? 'sudah ada, dilewati.' : 'dibuat.'));

        if ($admin !== null && $dariEnv === '') {
            $this->warn("Sandi sementara (hanya tampil sekali): {$sandi}");
        }

        $this->info('Pemasangan selesai. Masuk di '.url('/admin/login').', ganti sandi, pasang verifikasi dua langkah, lalu jalankan php artisan pondok:periksa.');

        return self::SUCCESS;
    }

    private function isian(string $opsi, string $label, bool $wajib = true): ?string
    {
        $nilai = $this->option($opsi);

        return $nilai ?? ($this->input->isInteractive() ? text($label, required: $wajib) : null);
    }
}
