<?php

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Unit;
use App\Models\User;
use App\Support\Peran;
use Database\Seeders\PeranSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
*/

pest()->extend(TestCase::class)->in('Unit');

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Mcp');

/*
|--------------------------------------------------------------------------
| Helper
|--------------------------------------------------------------------------
*/

/** Buat peran & izin bawaan (config/nuqth_izin.php) bila belum ada. */
function seedPeran(): void
{
    if (! Role::query()->where('name', Peran::SUPER_ADMIN)->exists()) {
        app(PeranSeeder::class)->run(app(PermissionRegistrar::class));
    }
}

/**
 * User aktif berperan tertentu, opsional ditugaskan ke unit.
 *
 * @param  list<Unit|int>  $units
 * @param  array<string, mixed>  $attributes
 */
function pengguna(string $peran, array $units = [], array $attributes = []): User
{
    seedPeran();

    $user = User::factory()->create($attributes);
    $user->assignRole($peran);
    $user->units()->sync(array_map(fn (Unit|int $u): int => $u instanceof Unit ? $u->id : $u, $units));

    return $user->fresh() ?? $user;
}

/** Super Admin aktif dengan verifikasi dua langkah terpasang (agar tidak dialihkan ke setup 2FA). */
function admin(): User
{
    return pengguna(Peran::SUPER_ADMIN, attributes: [
        'name' => 'Admin Uji',
        'app_authentication_secret' => 'JBSWY3DPEHPK3PXP',
    ]);
}

function unit(string $kode = 'TMI', string $jenjang = 'tmi'): Unit
{
    return Unit::query()->create(['kode' => $kode, 'nama' => "Unit {$kode}", 'jenjang' => $jenjang]);
}

/**
 * Actor agent dengan izin penuh pada skop uji.
 *
 * @param  list<string>  $permissions
 */
function agentActor(Risk $maxDirectRisk = Risk::R0, array $permissions = [Actor::ALL_PERMISSIONS]): Actor
{
    $owner = User::factory()->create(['name' => 'Penanggung Jawab Agent']);

    return Actor::agent(
        agentTokenId: 99,
        responsibleUserId: $owner->id,
        permissions: $permissions,
        maxDirectRisk: $maxDirectRisk,
    );
}

/**
 * Jalankan Action lewat ActionRunner.
 *
 * @param  class-string<Action>  $action
 * @param  array<string, mixed>  $input
 */
function jalankan(string $action, Actor|User $actor, array $input = [], bool $dryRun = false): ActionResult
{
    $actor = $actor instanceof User ? Actor::fromUser($actor) : $actor;

    return app(ActionRunner::class)->run(app($action), $actor, $input, $dryRun);
}
