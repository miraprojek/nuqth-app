<?php

use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Units\Pages\CreateUnit;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\AuditLog;
use App\Models\Unit;
use App\Models\User;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

it('Super Admin membuat unit lewat panel', function () {
    $this->actingAs(admin());

    Livewire::test(CreateUnit::class)
        ->fillForm(['kode' => 'SMP', 'nama' => 'SMP Nuqth', 'jenjang' => 'smp'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Unit::query()->where('kode', 'SMP')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'organisasi.buat_unit')->where('channel', 'web')->exists())->toBeTrue();
});

it('Super Admin membuat akun untuk setiap peran staf lewat panel', function (string $peran) {
    $this->actingAs(admin());
    $tmi = unit();

    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => "Akun {$peran}",
            'email' => "{$peran}@contoh.test",
            'password' => 'RahasiaKuat123',
            'password_confirmation' => 'RahasiaKuat123',
            'roles' => [$peran],
            'units' => [$tmi->id],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(User::query()->where('email', "{$peran}@contoh.test")->sole()->hasRole($peran))->toBeTrue();
})->with(['admin_unit', 'ustadz', 'bendahara', 'wali_kelas', 'santri']);

it('menampilkan form validasi dalam Bahasa Indonesia', function () {
    $this->actingAs(admin());

    Livewire::test(CreateUser::class)
        ->fillForm(['name' => '', 'email' => 'bukan-email', 'roles' => []])
        ->call('create')
        ->assertHasFormErrors(['name' => 'required', 'email' => 'email']);

    expect(__('validation.required', ['attribute' => 'nama']))->toBe('Nama wajib diisi.');
});

it('admin unit hanya melihat akun di unitnya', function () {
    $tmi = unit('TMI');
    $smk = unit('SMK', 'smk');
    $dalam = pengguna('ustadz', [$tmi]);
    $luar = pengguna('ustadz', [$smk]);

    $this->actingAs(pengguna('admin_unit', [$tmi]));

    Livewire::test(ListUsers::class)
        ->assertCanSeeTableRecords([$dalam])
        ->assertCanNotSeeTableRecords([$luar]);
});

it('Super Admin membuat peran kustom lewat panel', function () {
    $this->actingAs(admin());

    Livewire::test(CreateRole::class)
        ->fillForm(['name' => 'koordinator_bahasa', 'label' => 'Koordinator Bahasa', 'izin.kalender' => ['kalender.view']])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Role::findByName('koordinator_bahasa')->hasPermissionTo('kalender.view'))->toBeTrue();
});
