<?php

use App\Agent\Actor;
use App\Agent\Channel;
use App\Agent\Decision;
use App\Agent\Risk;
use App\Agent\RiskPolicy;

function agentWith(Risk $maxDirectRisk): Actor
{
    return Actor::agent(agentTokenId: 1, responsibleUserId: 1, permissions: ['*'], maxDirectRisk: $maxDirectRisk);
}

it('selalu mengizinkan manusia dan sistem menjalankan semua risiko', function (Risk $risk) {
    $policy = new RiskPolicy;

    expect($policy->decide($risk, new Actor(userId: 1, channel: Channel::Web)))->toBe(Decision::Execute)
        ->and($policy->decide($risk, Actor::system()))->toBe(Decision::Execute);
})->with(Risk::cases());

it('memutuskan aksi agent sesuai tingkat risiko dan batas token', function (Risk $risk, Risk $maxDirect, Decision $expected) {
    expect((new RiskPolicy)->decide($risk, agentWith($maxDirect)))->toBe($expected);
})->with([
    'R0 dengan token R0' => [Risk::R0, Risk::R0, Decision::Execute],
    'R1 dengan token R0' => [Risk::R1, Risk::R0, Decision::RequireApproval],
    'R1 dengan token R1' => [Risk::R1, Risk::R1, Decision::Execute],
    'R2 dengan token R1' => [Risk::R2, Risk::R1, Decision::RequireApproval],
    'R2 dengan token R3 tetap perlu persetujuan' => [Risk::R2, Risk::R3, Decision::RequireApproval],
    'R3 dengan token R3 tetap ditolak' => [Risk::R3, Risk::R3, Decision::Reject],
    'R3 dengan token R0' => [Risk::R3, Risk::R0, Decision::Reject],
]);

it('menandai hanya R0 sebagai baca', function () {
    expect(Risk::R0->writes())->toBeFalse()
        ->and(Risk::R1->writes())->toBeTrue()
        ->and(Risk::R3->writes())->toBeTrue()
        ->and(Risk::R1->isAtMost(Risk::R2))->toBeTrue()
        ->and(Risk::R3->isAtMost(Risk::R2))->toBeFalse();
});
