<?php

use App\Http\Controllers\Perangkat\ApiPerangkat;
use Illuminate\Support\Facades\Route;

/*
| API perangkat absen (SPEC §6.4 "API perangkat pembaca dengan token per perangkat").
| REST API v1 untuk aplikasi lain menyusul di Fase 11.
*/
Route::prefix('perangkat/v1')
    ->middleware(['perangkat', 'throttle:perangkat'])
    ->name('api.perangkat.')
    ->group(function (): void {
        Route::get('ping', [ApiPerangkat::class, 'ping'])->name('ping');
        Route::post('tempel', [ApiPerangkat::class, 'tempel'])->name('tempel');
        Route::post('wajah', [ApiPerangkat::class, 'wajah'])->name('wajah');
    });
