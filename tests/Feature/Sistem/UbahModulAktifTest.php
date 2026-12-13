<?php

use App\Actions\Sistem\UbahModulAktif;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\ResultStatus;
use App\Agent\Risk;
use App\Models\AuditLog;
use App\Models\FeatureFlag;
use App\Support\FeatureFlags;
use Illuminate\Validation\ValidationException;

it('mematikan modul dan mencatat di audit dengan subjek feature flag', function () {
    $result = app(ActionRunner::class)->run(app(UbahModulAktif::class), Actor::fromUser(admin()), [
        'key' => 'spmb',
        'enabled' => false,
    ]);

    expect($result->isOk())->toBeTrue()
        ->and(app(FeatureFlags::class)->enabled('spmb'))->toBeFalse();

    $log = AuditLog::sole();

    expect($log->action)->toBe('sistem.ubah_modul_aktif')
        ->and($log->subject_type)->toBe((new FeatureFlag)->getMorphClass())
        ->and($log->before)->toBe(['enabled' => true])
        ->and($log->after)->toBe(['enabled' => false]);
});

it('mendukung override per unit', function () {
    $tmi = unit();

    app(ActionRunner::class)->run(app(UbahModulAktif::class), Actor::fromUser(admin()), [
        'key' => 'bos',
        'enabled' => true,
        'unit_id' => $tmi->id,
    ]);

    expect(app(FeatureFlags::class)->enabled('bos', $tmi->id))->toBeTrue()
        ->and(app(FeatureFlags::class)->enabled('bos'))->toBeFalse();
});

it('menolak modul yang tidak terdaftar', function () {
    app(ActionRunner::class)->run(app(UbahModulAktif::class), Actor::fromUser(admin()), [
        'key' => 'judi_online',
        'enabled' => true,
    ]);
})->throws(ValidationException::class);

it('menolak AI agent mengubah modul (R3)', function () {
    $result = app(ActionRunner::class)->run(app(UbahModulAktif::class), agentActor(Risk::R3), [
        'key' => 'spmb',
        'enabled' => false,
    ]);

    expect($result->status)->toBe(ResultStatus::Rejected)
        ->and(app(FeatureFlags::class)->enabled('spmb'))->toBeTrue();
});
