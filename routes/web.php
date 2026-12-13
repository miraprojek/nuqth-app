<?php

use App\Http\Controllers\KembaliDariMasukSebagai;
use Illuminate\Support\Facades\Route;

// Halaman publik (SPEC §11) — diisi lengkap di Fase 10.
Route::view('/', 'public.beranda')->name('beranda');

// Portal santri & wali (SPEC §2 prinsip 5) — autentikasi & isi di Fase 10.
Route::view('/portal', 'portal.index')->name('portal');

// Kembali dari "masuk sebagai" (SPEC §6.1, hanya Super Admin, tercatat di audit).
Route::post('/admin/masuk-sebagai/kembali', KembaliDariMasukSebagai::class)
    ->middleware('auth')
    ->name('masuk-sebagai.kembali');
