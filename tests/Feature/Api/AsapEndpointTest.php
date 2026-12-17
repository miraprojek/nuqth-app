<?php

use App\Api\Katalog;
use App\Api\Skop;
use App\Support\Peran;

/*
| Asap: setiap endpoint GET katalog menjawab 200 (bukan 500) untuk token berskop penuh milik Super Admin.
*/

it('semua endpoint GET katalog menjawab 200 dengan data minimal', function () {
    $u = unit();
    $kelas = kelasUji($u, taAktif($u));
    $santri = santriUji($u, $kelas);
    $admin = pengguna(Peran::SUPER_ADMIN);
    $token = $admin->createToken('asap', Skop::kode(), now()->addDay())->plainTextToken;

    foreach (Katalog::semua() as $e) {
        if ($e->metode !== 'GET') {
            continue;
        }
        $jalur = str_replace('{santri}', (string) $santri->id, $e->jalur);
        $r = $this->withToken($token)->getJson('/api/v1/'.$jalur);
        expect($r->status())->toBe(200, $e->nama.': '.$r->getContent());
    }
});
