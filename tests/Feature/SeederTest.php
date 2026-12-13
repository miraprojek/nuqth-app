<?php

use App\Models\AuditLog;
use App\Models\FeatureFlag;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ProductionSeeder;

it('ProductionSeeder mengisi pengaturan & modul bawaan tanpa menimpa nilai yang ada', function () {
    Setting::create(['key' => 'istilah.santri', 'value' => 'Siswa']);

    $this->seed(ProductionSeeder::class);
    $this->seed(ProductionSeeder::class);

    expect(Setting::count())->toBe(count(config('nuqth.settings')))
        ->and(FeatureFlag::count())->toBe(count(config('nuqth.modules')))
        ->and(istilah('santri'))->toBe('Siswa');
});

it('DatabaseSeeder membuat admin demo dan mencatat perubahan identitas di audit', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = User::where('email', config('nuqth.demo.admin_email'))->sole();

    expect($admin->isActive())->toBeTrue()
        ->and(pengaturan('pondok.nama'))->toContain('Demo')
        ->and(AuditLog::where('action', 'sistem.ubah_pengaturan')->where('channel', 'system')->exists())->toBeTrue();
});
