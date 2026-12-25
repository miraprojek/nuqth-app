<?php

use App\Jobs\DetakAntrean;
use App\Providers\AppServiceProvider;
use App\Support\Settings;
use App\Support\Sistem\Detak;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

/** Keadaan server production yang benar; tiap tes merusak satu syarat. */
function siapProduksi(): void
{
    app()->detectEnvironment(fn (): string => 'production');
    config([
        'app.debug' => false, 'app.url' => 'https://pondok.contoh.id', 'session.secure' => true, 'queue.default' => 'database',
        'nuqth_ai.urutan_bawaan' => ['groq'], 'mail.default' => 'smtp',
    ]);
    Detak::catat(Detak::PENJADWAL);
    Detak::catat(Detak::ANTREAN);
}

it('lulus bila semua syarat production terpenuhi', function () {
    siapProduksi();

    $this->artisan('pondok:periksa')->expectsOutputToContain('Semua pemeriksaan wajib lulus.')->assertExitCode(0);
});

it('gagal dengan kode 1 bila satu syarat dilanggar', function (Closure $rusak, string $pesan) {
    siapProduksi();
    $rusak();

    $this->artisan('pondok:periksa')->expectsOutputToContain($pesan)->expectsOutputToContain('1 pemeriksaan gagal')->assertExitCode(1);
})->with([
    'bukan production' => [fn () => app()->detectEnvironment(fn (): string => 'local'), 'APP_ENV harus production'],
    'debug menyala' => [fn () => config(['app.debug' => true]), 'APP_DEBUG harus false'],
    'kunci kosong' => [fn () => config(['app.key' => '']), 'APP_KEY kosong'],
    'tanpa HTTPS' => [fn () => config(['app.url' => 'http://pondok.contoh.id']), 'APP_URL harus diawali https://'],
    'cookie tidak aman' => [fn () => config(['session.secure' => null]), 'SESSION_SECURE_COOKIE harus true'],
    'antrean sync' => [fn () => config(['queue.default' => 'sync']), 'QUEUE_CONNECTION tidak boleh sync'],
    'AI fake dari env' => [fn () => config(['nuqth_ai.urutan_bawaan' => ['groq', 'fake']]), 'Penyedia `fake` masih dipakai'],
    'AI fake dari pengaturan' => [fn () => app(Settings::class)->set('ai.urutan_penyedia', 'fake'), 'Penyedia `fake` masih dipakai'],
    'penjadwal mati' => [fn () => Cache::put('sistem.detak.penjadwal', now()->subMinutes(6)->getTimestamp()), 'Pasang cron'],
    'antrean mati' => [fn () => Cache::forget('sistem.detak.antrean'), 'Belum pernah terdeteksi. Periksa Supervisor'],
]);

it('mencatat detak lewat penjadwal dan antrean', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('detak-penjadwal')->assertExitCode(0);
    expect(Detak::terakhir(Detak::ANTREAN))->toBeNull();

    DetakAntrean::dispatchSync();

    expect(Detak::terakhir(Detak::ANTREAN)?->diffInSeconds(now()))->toBeLessThan(5);
});

it('memercayai header proxy hanya dari alamat terdaftar', function () {
    Route::get('/uji-proxy', fn () => response()->json(['aman' => request()->isSecure(), 'ip' => request()->ip(), 'host' => request()->getHost()]));
    $header = ['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.9', 'X-Forwarded-Host' => 'jahat.contoh'];

    $this->getJson('/uji-proxy', $header)->assertExactJson(['aman' => false, 'ip' => '127.0.0.1', 'host' => '127.0.0.1']);

    try {
        config(['nuqth.proxy_tepercaya' => '10.0.0.1, 127.0.0.1']);
        (new AppServiceProvider(app()))->boot();

        $this->getJson('/uji-proxy', $header)->assertExactJson(['aman' => true, 'ip' => '203.0.113.9', 'host' => '127.0.0.1'])
            ->assertHeader('Strict-Transport-Security');
    } finally {
        TrustProxies::flushState();
    }
});
