<?php

namespace Database\Seeders;

use App\Support\Peran;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Sinkron peran & izin dari config/nuqth_izin.php (SPEC §5, D-016). Idempoten.
 *
 * Izin bawaan hanya diberikan untuk peran yang baru dibuat atau izin yang baru terdaftar,
 * sehingga perubahan izin peran oleh pondok tidak tertimpa saat seeder dijalankan ulang.
 */
class PeranSeeder extends Seeder
{
    public function run(PermissionRegistrar $registrar): void
    {
        $registrar->forgetCachedPermissions();

        $izinBaru = [];

        foreach (Peran::semuaIzin() as $izin) {
            $permission = Permission::findOrCreate($izin, 'web');

            if ($permission->wasRecentlyCreated) {
                $izinBaru[] = $izin;
            }
        }

        foreach (array_keys(Peran::bawaan()) as $slug) {
            $role = Role::findOrCreate($slug, 'web');
            $bawaan = Peran::izinBawaan($slug);
            $beri = $role->wasRecentlyCreated ? $bawaan : array_values(array_intersect($bawaan, $izinBaru));

            if ($beri !== []) {
                $role->givePermissionTo($beri);
            }
        }

        $registrar->forgetCachedPermissions();
    }
}
