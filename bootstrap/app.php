<?php

use App\Api\Masalah;
use App\Http\Middleware\AksesPortal;
use App\Http\Middleware\AksesTugasUjian;
use App\Http\Middleware\Api\AutentikasiApi;
use App\Http\Middleware\Api\Idempoten;
use App\Http\Middleware\Api\PeriksaSkop;
use App\Http\Middleware\AutentikasiPerangkat;
use App\Http\Middleware\HeaderKeamanan;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(HeaderKeamanan::class);
        $middleware->alias(['perangkat' => AutentikasiPerangkat::class, 'api.token' => AutentikasiApi::class, 'skop' => PeriksaSkop::class, 'idempoten' => Idempoten::class]);

        // Satu halaman masuk untuk semua peran; tanpa ini rute ber-`auth` membalas 500 karena rute `login` tidak ada.
        $middleware->redirectGuestsTo(fn (): string => route('filament.admin.auth.login'));

        // Login diperiksa sebelum data dicari, supaya tamu tidak bisa membedakan ID yang ada dan yang tidak ada.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: AksesPortal::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: AksesTugasUjian::class);

        // Kiosk berjalan seharian (token CSRF sesi kedaluwarsa); autentikasinya cookie perangkat
        // SameSite=Strict yang tidak terkirim pada permintaan lintas situs (D-042).
        $middleware->preventRequestForgery(except: ['kiosk/tempel', 'kiosk/wajah']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // PIN belanja tidak boleh ikut tersimpan di sesi sebagai isian lama.
        $exceptions->dontFlash(['pin_belanja', 'pin_baru', 'pin_baru_confirmation']);
        // REST API v1: semua galat berformat RFC 9457 Problem Details (D-120).
        $exceptions->render(fn (Throwable $e, Request $request) => $request->is('api/v1', 'api/v1/*') ? Masalah::dariException($e) : null);
    })->create();
