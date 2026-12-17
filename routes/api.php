<?php

use App\Api\Katalog;
use App\Http\Controllers\Perangkat\ApiPerangkat;
use Illuminate\Support\Facades\Route;

/*
| API perangkat absen (SPEC §6.4 "API perangkat pembaca dengan token per perangkat").
*/
Route::prefix('perangkat/v1')
    ->middleware(['perangkat', 'throttle:perangkat'])
    ->name('api.perangkat.')
    ->group(function (): void {
        Route::get('ping', [ApiPerangkat::class, 'ping'])->name('ping');
        Route::post('tempel', [ApiPerangkat::class, 'tempel'])->name('tempel');
        Route::post('wajah', [ApiPerangkat::class, 'wajah'])->name('wajah');
    });

/*
| REST API v1 (SPEC §12, D-120…D-124): token Sanctum berskop. Setiap endpoint dideklarasikan di
| App\Api\Katalog (juga sumber dokumentasi OpenAPI /docs/api dan tes kontrak).
*/
Route::prefix('v1')
    ->middleware(['api.token', 'throttle:api-v1'])
    ->name('api.v1.')
    ->group(function (): void {
        foreach (Katalog::semua() as $e) {
            $middleware = array_values(array_filter([
                $e->skop === null ? null : 'skop:'.$e->skop,
                in_array($e->metode, ['POST', 'PATCH'], true) ? 'idempoten:'.($e->idempoten ? 'wajib' : 'opsional') : null,
            ]));

            Route::match([$e->metode], $e->jalur, $e->aksi)->middleware($middleware)->name($e->nama)->whereNumber($e->parameterJalur());
        }
    });
