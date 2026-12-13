<?php

use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

/** Admin aktif (Fase 0: semua user aktif punya semua izin). */
function admin(): User
{
    return User::factory()->create(['name' => 'Admin Uji']);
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
