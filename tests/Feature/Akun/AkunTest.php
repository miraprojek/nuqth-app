<?php

use App\Actions\Akun\BuatAkun;
use App\Actions\Akun\Reset2faAkun;
use App\Actions\Akun\ResetSandiAkun;
use App\Actions\Akun\UbahAkun;
use App\Actions\Akun\UbahPeranAkun;
use App\Actions\Akun\UbahStatusAkun;
use App\Agent\Actor;
use App\Agent\ResultStatus;
use App\Agent\Risk;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

function dataAkun(array $ubah = []): array
{
    return [
        'name' => 'Ust. Ahmad',
        'email' => 'Ahmad@Nuqth.test ',
        'phone' => '0812-3456-7890',
        'password' => 'RahasiaKuat123',
        'roles' => ['ustadz'],
        ...$ubah,
    ];
}

it('membuat akun dengan peran, unit, nomor HP ternormalisasi, dan wajib ganti sandi', function () {
    $tmi = unit();

    $result = jalankan(BuatAkun::class, admin(), dataAkun(['units' => [$tmi->id]]));

    $user = User::query()->where('email', 'ahmad@nuqth.test')->sole();

    expect($result->isOk())->toBeTrue()
        ->and(json_encode($result->data))->not->toContain('RahasiaKuat123')
        ->and($user->phone)->toBe('6281234567890')
        ->and($user->hasRole('ustadz'))->toBeTrue()
        ->and($user->units->pluck('id')->all())->toBe([$tmi->id])
        ->and($user->wajib_ganti_sandi)->toBeTrue()
        ->and(Hash::check('RahasiaKuat123', $user->password))->toBeTrue();

    $log = AuditLog::query()->where('action', 'akun.buat_akun')->sole();
    expect($log->risk)->toBe(Risk::R2)
        ->and(json_encode([$log->before, $log->after]))->not->toContain('RahasiaKuat123');
});

it('menolak nomor HP tidak valid', function () {
    expect(fn () => jalankan(BuatAkun::class, admin(), dataAkun(['phone' => '12345'])))
        ->toThrow(ValidationException::class);
});

it('admin unit hanya membuat akun di unitnya dan tidak boleh memberi peran istimewa', function () {
    $tmi = unit('TMI');
    $smk = unit('SMK', 'smk');
    $adminUnit = pengguna('admin_unit', [$tmi]);

    expect(jalankan(BuatAkun::class, $adminUnit, dataAkun(['units' => [$tmi->id]]))->isOk())->toBeTrue();

    expect(fn () => jalankan(BuatAkun::class, $adminUnit, dataAkun(['email' => 'a@nuqth.test', 'units' => [$smk->id]])))
        ->toThrow(AuthorizationException::class);
    expect(fn () => jalankan(BuatAkun::class, $adminUnit, dataAkun(['email' => 'b@nuqth.test'])))
        ->toThrow(AuthorizationException::class);
    expect(fn () => jalankan(BuatAkun::class, $adminUnit, dataAkun(['email' => 'c@nuqth.test', 'roles' => ['bendahara'], 'units' => [$tmi->id]])))
        ->toThrow(AuthorizationException::class);
});

it('admin unit tidak bisa melihat atau mengubah akun di unit lain', function () {
    $tmi = unit('TMI');
    $smk = unit('SMK', 'smk');
    $adminUnit = pengguna('admin_unit', [$tmi]);
    $ustadzSmk = pengguna('ustadz', [$smk]);

    expect(fn () => jalankan(UbahAkun::class, $adminUnit, ['user_id' => $ustadzSmk->id, 'name' => 'X']))
        ->toThrow(AuthorizationException::class);

    $this->actingAs($adminUnit)->get("/admin/pengguna/{$ustadzSmk->id}/ubah")->assertNotFound();
});

it('admin unit menambah unitnya tanpa mencabut unit lain yang tidak dikelolanya', function () {
    $tmi = unit('TMI');
    $smk = unit('SMK', 'smk');
    $adminUnit = pengguna('admin_unit', [$tmi]);
    $ustadz = pengguna('ustadz', [$tmi, $smk]);

    jalankan(UbahAkun::class, $adminUnit, ['user_id' => $ustadz->id, 'units' => []]);

    expect($ustadz->fresh()->units->pluck('id')->all())->toBe([$smk->id]);
});

it('tidak boleh mengubah peran atau status akun sendiri', function () {
    $admin = admin();
    admin(); // Super Admin kedua

    expect(fn () => jalankan(UbahPeranAkun::class, $admin, ['user_id' => $admin->id, 'roles' => ['ustadz']]))
        ->toThrow(AuthorizationException::class);
    expect(fn () => jalankan(UbahStatusAkun::class, $admin, ['user_id' => $admin->id, 'status' => 'nonaktif']))
        ->toThrow(AuthorizationException::class);
});

it('membatasi Super Admin aktif maksimal dua akun', function () {
    $admin = admin();
    admin();

    expect(fn () => jalankan(BuatAkun::class, $admin, dataAkun(['roles' => ['super_admin']])))
        ->toThrow(ValidationException::class);

    $ustadz = pengguna('ustadz', [unit()]);
    expect(fn () => jalankan(UbahPeranAkun::class, $admin, ['user_id' => $ustadz->id, 'roles' => ['super_admin']]))
        ->toThrow(ValidationException::class);
});

it('melindungi Super Admin aktif terakhir', function () {
    $sistem = Actor::system();
    $admin = admin();

    expect(fn () => jalankan(UbahStatusAkun::class, $sistem, ['user_id' => $admin->id, 'status' => 'nonaktif']))
        ->toThrow(ValidationException::class);
    expect(fn () => jalankan(UbahPeranAkun::class, $sistem, ['user_id' => $admin->id, 'roles' => ['mudir']]))
        ->toThrow(ValidationException::class);
});

it('menonaktifkan akun mengakhiri sesinya dan menolak akses panel', function () {
    $ustadz = pengguna('ustadz', [unit()]);
    DB::table('sessions')->insert(['id' => 'sesi-uji', 'user_id' => $ustadz->id, 'payload' => '', 'last_activity' => time()]);

    jalankan(UbahStatusAkun::class, admin(), ['user_id' => $ustadz->id, 'status' => 'nonaktif']);

    expect(DB::table('sessions')->where('user_id', $ustadz->id)->count())->toBe(0);

    $this->actingAs($ustadz->fresh())->get('/admin')->assertForbidden();
});

it('reset sandi menandai wajib ganti sandi, mengakhiri sesi, dan tidak mencatat sandi', function () {
    $ustadz = pengguna('ustadz', [unit()], ['wajib_ganti_sandi' => false]);
    DB::table('sessions')->insert(['id' => 'sesi-uji', 'user_id' => $ustadz->id, 'payload' => '', 'last_activity' => time()]);

    $result = jalankan(ResetSandiAkun::class, admin(), ['user_id' => $ustadz->id, 'password' => 'SandiBaru2026', 'password_confirmation' => 'SandiBaru2026']);

    $ustadz->refresh();
    $log = AuditLog::query()->where('action', 'akun.reset_sandi_akun')->sole();

    expect(Hash::check('SandiBaru2026', $ustadz->password))->toBeTrue()
        ->and($ustadz->wajib_ganti_sandi)->toBeTrue()
        ->and(DB::table('sessions')->where('user_id', $ustadz->id)->count())->toBe(0)
        ->and(json_encode([$result->data, $log->before, $log->after, $log->input ?? null]))->not->toContain('SandiBaru2026');
});

it('mereset verifikasi dua langkah', function () {
    $bendahara = pengguna('bendahara', attributes: ['app_authentication_secret' => 'JBSWY3DPEHPK3PXP']);

    jalankan(Reset2faAkun::class, admin(), ['user_id' => $bendahara->id]);

    expect($bendahara->fresh()->hasAppAuthentication())->toBeFalse();
});

it('aksi akun R2/R3 tidak dijalankan langsung oleh agent', function () {
    $ustadz = pengguna('ustadz', [unit()]);

    expect(jalankan(BuatAkun::class, agentActor(Risk::R1), dataAkun())->status)->not->toBe(ResultStatus::Ok)
        ->and(jalankan(UbahStatusAkun::class, agentActor(Risk::R1), ['user_id' => $ustadz->id, 'status' => 'nonaktif'])->status)->toBe(ResultStatus::Rejected)
        ->and($ustadz->fresh()->isActive())->toBeTrue();
});
