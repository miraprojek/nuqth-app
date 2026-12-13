<?php

use App\Agent\Actor;
use App\Agent\Channel;
use App\Agent\Risk;
use App\Models\User;

it('membuat actor dari user aktif dengan semua izin (Fase 0)', function () {
    $user = (new User)->forceFill(['id' => 7, 'status' => User::STATUS_AKTIF]);

    $actor = Actor::fromUser($user, Channel::Web, '127.0.0.1');

    expect($actor->userId)->toBe(7)
        ->and($actor->channel)->toBe(Channel::Web)
        ->and($actor->ip)->toBe('127.0.0.1')
        ->and($actor->isAgent())->toBeFalse()
        ->and($actor->isSystem())->toBeFalse()
        ->and($actor->can('apa.saja'))->toBeTrue();
});

it('tidak memberi izin kepada user nonaktif', function () {
    $user = (new User)->forceFill(['id' => 8, 'status' => User::STATUS_NONAKTIF]);

    expect(Actor::fromUser($user)->can('pengaturan.update'))->toBeFalse();
});

it('membuat actor sistem dan agent', function () {
    $system = Actor::system();
    $agent = Actor::agent(agentTokenId: 5, responsibleUserId: 2, permissions: ['santri.view'], maxDirectRisk: Risk::R1);

    expect($system->isSystem())->toBeTrue()
        ->and($system->channel)->toBe(Channel::System)
        ->and($agent->isAgent())->toBeTrue()
        ->and($agent->channel)->toBe(Channel::Mcp)
        ->and($agent->userId)->toBe(2)
        ->and($agent->maxDirectRisk)->toBe(Risk::R1)
        ->and($agent->can('santri.view'))->toBeTrue()
        ->and($agent->can('santri.create'))->toBeFalse();
});
