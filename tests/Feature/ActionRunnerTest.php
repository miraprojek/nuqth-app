<?php

use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Agent\ResultStatus;
use App\Agent\Risk;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Support\FeatureFlags;
use App\Support\Masker;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\CatatContoh;

function runner(): ActionRunner
{
    return app(ActionRunner::class);
}

it('menjalankan action dan mencatat audit lengkap', function () {
    $user = admin();
    $actor = Actor::fromUser($user, Channel::Web, '10.0.0.1', 'PestBrowser');

    $result = runner()->run(new CatatContoh, $actor, [
        'nilai' => 'satu',
        'no_hp' => '08123456789',
        'password' => 'rahasia',
    ]);

    expect($result->status)->toBe(ResultStatus::Ok)
        ->and(Setting::where('key', 'contoh.nilai')->exists())->toBeTrue();

    $log = AuditLog::sole();

    expect($log->user_id)->toBe($user->id)
        ->and($log->channel)->toBe(Channel::Web)
        ->and($log->risk)->toBe(Risk::R1)
        ->and($log->action)->toBe('tests.fixtures.catat_contoh')
        ->and($log->subject_type)->toBe((new Setting)->getMorphClass())
        ->and($log->subject_id)->toBe($result->data['id'])
        ->and($log->after)->toBe(['nilai' => 'satu'])
        ->and($log->ip)->toBe('10.0.0.1')
        ->and($log->meta['input']['no_hp'])->toBe('0812****789')
        ->and($log->meta['input']['password'])->toBe(Masker::HIDDEN);
});

it('tidak mencatat audit untuk action R0', function () {
    runner()->run(new CatatContoh(Risk::R0), Actor::system(), ['nilai' => 'baca']);

    expect(AuditLog::count())->toBe(0);
});

it('dry_run mengembalikan pratinjau tanpa menyimpan dan tanpa audit', function () {
    $result = runner()->run(new CatatContoh, Actor::fromUser(admin()), ['nilai' => 'uji'], dryRun: true);

    expect($result->isOk())->toBeTrue()
        ->and($result->dryRun)->toBeTrue()
        ->and($result->toArray()['preview']['after'])->toBe(['nilai' => 'uji'])
        ->and(Setting::where('key', 'contoh.nilai')->exists())->toBeFalse()
        ->and(AuditLog::count())->toBe(0);
});

it('melempar ValidationException bila input tidak valid', function () {
    runner()->run(new CatatContoh, Actor::fromUser(admin()), ['nilai' => '']);
})->throws(ValidationException::class);

it('melempar AuthorizationException bila actor tidak punya izin', function () {
    $agent = agentActor(Risk::R3, ['santri.view']);

    runner()->run(new CatatContoh, $agent, ['nilai' => 'x']);
})->throws(AuthorizationException::class);

it('menolak action dari modul yang dimatikan', function () {
    app(FeatureFlags::class)->set('koperasi', false);

    $result = runner()->run(new CatatContoh(feature: 'koperasi'), Actor::fromUser(admin()), ['nilai' => 'x']);

    expect($result->status)->toBe(ResultStatus::Rejected)
        ->and($result->message)->toContain('koperasi')
        ->and(Setting::where('key', 'contoh.nilai')->exists())->toBeFalse();
});

it('menjalankan R1 dari agent bila token mengizinkan R1, dengan kanal mcp di audit', function () {
    $agent = agentActor(Risk::R1);

    $result = runner()->run(new CatatContoh(Risk::R1), $agent, ['nilai' => 'agent']);

    expect($result->isOk())->toBeTrue()
        ->and(AuditLog::sole()->channel)->toBe(Channel::Mcp)
        ->and(AuditLog::sole()->agent_token_id)->toBe(99);
});

it('tidak mengubah data saat agent menjalankan R2 (perlu persetujuan manusia)', function () {
    $result = runner()->run(new CatatContoh(Risk::R2), agentActor(Risk::R3), ['nilai' => 'massal']);

    expect($result->status)->toBe(ResultStatus::Rejected)
        ->and($result->message)->toContain('persetujuan')
        ->and(Setting::where('key', 'contoh.nilai')->exists())->toBeFalse()
        ->and(AuditLog::count())->toBe(0);
});

it('mengizinkan dry_run R2 untuk agent tanpa mengubah data', function () {
    $result = runner()->run(new CatatContoh(Risk::R2), agentActor(), ['nilai' => 'pratinjau'], dryRun: true);

    expect($result->isOk())->toBeTrue()
        ->and($result->dryRun)->toBeTrue()
        ->and(Setting::where('key', 'contoh.nilai')->exists())->toBeFalse();
});

it('selalu menolak R3 dari agent, termasuk dry_run', function (bool $dryRun) {
    $result = runner()->run(new CatatContoh(Risk::R3), agentActor(Risk::R3), ['nilai' => 'x'], $dryRun);

    expect($result->status)->toBe(ResultStatus::Rejected)
        ->and($result->message)->toContain('tidak tersedia untuk AI agent')
        ->and(Setting::where('key', 'contoh.nilai')->exists())->toBeFalse();
})->with([false, true]);
