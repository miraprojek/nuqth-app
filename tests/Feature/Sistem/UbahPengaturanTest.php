<?php

use App\Actions\Sistem\UbahPengaturan;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\ResultStatus;
use App\Agent\Risk;
use App\Models\AuditLog;
use Illuminate\Validation\ValidationException;

function ubahPengaturan(Actor $actor, array $values): ActionResult
{
    return app(ActionRunner::class)->run(app(UbahPengaturan::class), $actor, ['values' => $values]);
}

it('mengubah istilah dan mencatat sebelum/sesudah di audit', function () {
    $user = admin();

    $result = ubahPengaturan(Actor::fromUser($user), ['istilah' => ['santri' => 'Siswa', 'ustadz' => 'Ustadz']]);

    expect($result->isOk())->toBeTrue()
        ->and($result->data['changed'])->toBe(['istilah.santri'])
        ->and(istilah('santri'))->toBe('Siswa');

    $log = AuditLog::sole();

    expect($log->action)->toBe('sistem.ubah_pengaturan')
        ->and($log->risk)->toBe(Risk::R3)
        ->and($log->user_id)->toBe($user->id)
        ->and($log->before)->toBe(['istilah.santri' => 'Santri'])
        ->and($log->after)->toBe(['istilah.santri' => 'Siswa']);
});

it('memberi peringatan bila tidak ada perubahan', function () {
    $result = ubahPengaturan(Actor::fromUser(admin()), ['istilah' => ['santri' => 'Santri']]);

    expect($result->warnings)->toBe(['Tidak ada perubahan.'])
        ->and($result->data['changed'])->toBe([])
        ->and(AuditLog::count())->toBe(0);
});

it('menganggap isian kosong (null) sama dengan string kosong, tanpa perubahan palsu', function () {
    $result = ubahPengaturan(Actor::fromUser(admin()), ['pondok' => ['alamat' => null, 'email' => null]]);

    expect($result->data['changed'])->toBe([])
        ->and(AuditLog::count())->toBe(0);
});

it('menolak kunci pengaturan yang tidak dikenal', function () {
    ubahPengaturan(Actor::fromUser(admin()), ['rahasia' => ['api_key' => 'x']]);
})->throws(ValidationException::class);

it('menolak istilah kosong', function () {
    ubahPengaturan(Actor::fromUser(admin()), ['istilah' => ['santri' => '']]);
})->throws(ValidationException::class);

it('menolak AI agent mengubah pengaturan (R3)', function () {
    $result = ubahPengaturan(agentActor(Risk::R3), ['istilah' => ['santri' => 'Murid']]);

    expect($result->status)->toBe(ResultStatus::Rejected)
        ->and(istilah('santri'))->toBe('Santri')
        ->and(AuditLog::count())->toBe(0);
});
