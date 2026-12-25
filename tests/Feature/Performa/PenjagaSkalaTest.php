<?php

use App\Models\Setting;
use App\Support\Skala\PenjagaSkala;
use Database\Seeders\SkalaSeeder;
use Illuminate\Support\Facades\DB;

/** Penjaga uji skala (D-245): data massal tidak pernah masuk ke basis data selain `nuqth_bench`. */
it('menolak basis data selain nuqth_bench tanpa menulis satu baris pun', function (): void {
    $sebelum = [Setting::query()->count(), DB::table('santri')->count(), DB::table('users')->count()];
    $tulis = [];
    DB::listen(function ($q) use (&$tulis): void {
        $tulis[] = $q->sql;
    });

    expect(fn () => $this->seed(SkalaSeeder::class))->toThrow(RuntimeException::class, 'nuqth_bench')
        ->and($tulis)->toBe([])
        ->and([Setting::query()->count(), DB::table('santri')->count(), DB::table('users')->count()])->toBe($sebelum);
});

it('menolak production walau nama basis datanya cocok', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    DB::connection()->setDatabaseName(PenjagaSkala::BASIS_DATA);

    expect(fn () => PenjagaSkala::pastikan())->toThrow(RuntimeException::class, 'production');
});

it('menolak folder storage bersama dan menerima folder terpisah', function (): void {
    $asli = DB::connection()->getDatabaseName();
    $folder = storage_path();

    try {
        DB::connection()->setDatabaseName(PenjagaSkala::BASIS_DATA);
        app()->useStoragePath(base_path('storage'));
        expect(fn () => PenjagaSkala::pastikan())->toThrow(RuntimeException::class, 'LARAVEL_STORAGE_PATH');

        app()->useStoragePath(sys_get_temp_dir());
        PenjagaSkala::pastikan();
    } finally {
        DB::connection()->setDatabaseName($asli);
        app()->useStoragePath($folder);
    }
});
