<?php

use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Models\AuditLog;
use Tests\Fixtures\CatatContoh;

beforeEach(function () {
    app(ActionRunner::class)->run(new CatatContoh, Actor::system(), ['nilai' => 'x']);
    $this->log = AuditLog::sole();
});

it('tidak bisa diubah', function () {
    $this->log->update(['action' => 'dipalsukan']);
})->throws(LogicException::class, 'tidak boleh diubah');

it('tidak bisa dihapus', function () {
    $this->log->delete();
})->throws(LogicException::class, 'tidak boleh dihapus');

it('mencatat aksi sistem tanpa user', function () {
    expect($this->log->user_id)->toBeNull()
        ->and($this->log->channel->value)->toBe('system');
});
