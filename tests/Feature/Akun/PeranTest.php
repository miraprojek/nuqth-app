<?php

use App\Actions\Akun\BuatPeran;
use App\Actions\Akun\UbahIzinPeran;
use App\Agent\Actor;
use App\Models\User;
use App\Support\Peran;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

it('membuat peran kustom dengan izin terpilih', function () {
    jalankan(BuatPeran::class, admin(), ['name' => 'koordinator_tahfidz', 'label' => 'Koordinator Tahfidz', 'permissions' => ['kalender.view', 'kalender.create']]);

    $role = Role::findByName('koordinator_tahfidz');

    expect($role->permissions->pluck('name')->sort()->values()->all())->toBe(['kalender.create', 'kalender.view'])
        ->and(Peran::label('koordinator_tahfidz'))->toBe('Koordinator Tahfidz');
});

it('menolak izin yang tidak terdaftar', function () {
    expect(fn () => jalankan(BuatPeran::class, admin(), ['name' => 'x', 'label' => 'X', 'permissions' => ['keuangan.hapus_semua']]))
        ->toThrow(ValidationException::class);
});

it('mengubah izin peran dan langsung berlaku untuk penggunanya', function () {
    $ustadz = pengguna('ustadz', [unit()]);
    expect($ustadz->can('kalender.create'))->toBeFalse();

    jalankan(UbahIzinPeran::class, admin(), ['role' => 'ustadz', 'permissions' => ['kalender.view', 'kalender.create']]);

    expect(User::query()->find($ustadz->id)->can('kalender.create'))->toBeTrue();
});

it('izin Super Admin tidak dapat diubah', function () {
    expect(fn () => jalankan(UbahIzinPeran::class, admin(), ['role' => 'super_admin', 'permissions' => []]))
        ->toThrow(ValidationException::class);
});

it('hanya pemegang peran.update yang boleh mengubah izin', function () {
    expect(fn () => jalankan(UbahIzinPeran::class, pengguna('mudir'), ['role' => 'ustadz', 'permissions' => []]))
        ->toThrow(AuthorizationException::class);
});

it('Actor dari user membawa izin spatie; Super Admin memegang semua izin', function () {
    $mudir = pengguna('mudir');
    $nonaktif = pengguna('admin_unit', [unit()], ['status' => User::STATUS_NONAKTIF]);

    expect(Actor::fromUser($mudir)->can('akun.view'))->toBeTrue()
        ->and(Actor::fromUser($mudir)->can('akun.create'))->toBeFalse()
        ->and(Actor::fromUser(admin())->can('apa.saja'))->toBeTrue()
        ->and(Actor::fromUser($nonaktif)->can('kalender.view'))->toBeFalse()
        ->and(Gate::forUser(admin())->allows('peran.update'))->toBeTrue();
});

it('menguraikan pola izin bawaan', function () {
    $semua = Peran::semuaIzin();

    expect(Peran::uraikan(['*']))->toEqualCanonicalizing($semua)
        ->and(Peran::uraikan(['kalender.*']))->toEqualCanonicalizing(['kalender.view', 'kalender.create', 'kalender.update', 'kalender.delete'])
        ->and(Peran::uraikan(['*.view']))->toContain('unit.view', 'akun.view')
        ->and(Peran::uraikan(['*.view']))->not->toContain('akun.create');
});
