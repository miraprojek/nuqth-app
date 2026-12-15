<?php

use App\Actions\Absensi\HapusFotoBuktiKedaluwarsa;
use App\Actions\Akademik\Ujian\SelesaikanUjian;
use App\Actions\Keuangan\SusutkanAsetBulanan;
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

// Fase 4: kumpulkan otomatis jawaban CBT peserta yang waktunya habis tetapi tidak menekan "Selesai".
Artisan::command('cbt:kumpulkan-kedaluwarsa', function () {
    $runner = app(ActionRunner::class);
    $jumlah = 0;

    foreach (SelesaikanUjian::kedaluwarsa() as $id) {
        $hasil = $runner->run(app(SelesaikanUjian::class), Actor::system(), ['peserta_id' => $id, 'alasan' => 'waktu_habis']);
        $jumlah += $hasil->isOk() ? 1 : 0;
    }

    $this->info("{$jumlah} pengerjaan CBT dikumpulkan otomatis.");
})->purpose('Kumpulkan & nilai otomatis pengerjaan CBT yang melewati batas waktu');

Schedule::command('cbt:kumpulkan-kedaluwarsa')->everyMinute()->withoutOverlapping();

// Fase 7: penyusutan aset tetap otomatis (D-086) — tanggal 1 untuk bulan sebelumnya, sebelum tutup buku.
Artisan::command('keuangan:susutkan {tahun?} {bulan?}', function (?string $tahun = null, ?string $bulan = null) {
    $hasil = app(ActionRunner::class)->run(app(SusutkanAsetBulanan::class), Actor::system(), array_filter(['tahun' => $tahun, 'bulan' => $bulan]));
    $this->info((string) $hasil->message);
})->purpose('Susutkan aset tetap untuk satu bulan (bawaan: bulan lalu)');

Schedule::command('keuangan:susutkan')->monthlyOn(1, '01:30');
