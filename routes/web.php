<?php

use Illuminate\Support\Facades\Route;

// Halaman publik (SPEC §11) — diisi lengkap di Fase 10.
Route::view('/', 'public.beranda')->name('beranda');

// Portal santri & wali (SPEC §2 prinsip 5) — autentikasi & isi di Fase 10.
Route::view('/portal', 'portal.index')->name('portal');
