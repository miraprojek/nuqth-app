<?php

use App\Actions\Absensi\HapusFotoBuktiKedaluwarsa;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Fase 3B: hapus foto bukti absen lokasi setelah masa retensi (minimisasi data, UU PDP).
Artisan::command('absensi:hapus-foto-bukti', function () {
    $hasil = app(ActionRunner::class)->run(app(HapusFotoBuktiKedaluwarsa::class), Actor::system());
    $this->info((string) $hasil->message);
})->purpose('Hapus berkas foto bukti absen lokasi yang melewati masa retensi');

Schedule::command('absensi:hapus-foto-bukti')->dailyAt('02:30');
