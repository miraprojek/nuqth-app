<?php

use App\Actions\Akademik\BuatAgendaKalender;
use App\Actions\Akademik\HapusAgendaKalender;
use App\Actions\Akademik\UbahAgendaKalender;
use App\Agent\Risk;
use App\Models\AuditLog;
use App\Models\KalenderEvent;
use App\Queries\KalenderAkademik;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

function agenda(array $data, $actor = null): KalenderEvent
{
    $result = jalankan(BuatAgendaKalender::class, $actor ?? admin(), $data);

    return KalenderEvent::query()->withoutGlobalScopes()->findOrFail($result->data['id']);
}

it('membuat, mengubah, dan menghapus agenda (soft delete) dengan audit R1', function () {
    $admin = admin();
    $e = agenda(['tanggal_mulai' => '2026-12-21', 'tanggal_selesai' => '2027-01-03', 'jenis' => 'libur', 'judul' => 'Libur semester'], $admin);

    jalankan(UbahAgendaKalender::class, $admin, ['agenda_id' => $e->id, 'judul' => 'Libur akhir semester']);
    expect($e->fresh()->judul)->toBe('Libur akhir semester');

    jalankan(HapusAgendaKalender::class, $admin, ['agenda_id' => $e->id]);
    expect(KalenderEvent::query()->find($e->id))->toBeNull()
        ->and(KalenderEvent::withTrashed()->find($e->id))->not->toBeNull();

    expect(AuditLog::query()->where('action', 'akademik.buat_agenda_kalender')->sole()->risk)->toBe(Risk::R1);
});

it('menolak tanggal selesai sebelum tanggal mulai', function () {
    expect(fn () => agenda(['tanggal_mulai' => '2026-12-21', 'tanggal_selesai' => '2026-12-20', 'jenis' => 'ujian', 'judul' => 'PAS']))
        ->toThrow(ValidationException::class);
});

it('agenda R1 dijalankan langsung oleh agent yang diizinkan', function () {
    $result = jalankan(BuatAgendaKalender::class, agentActor(Risk::R1), ['tanggal_mulai' => '2026-12-01', 'tanggal_selesai' => '2026-12-01', 'jenis' => 'kegiatan', 'judul' => 'Rapat']);

    expect($result->isOk())->toBeTrue()
        ->and(KalenderEvent::count())->toBe(1);
});

it('wakil kurikulum berunit tidak boleh membuat agenda untuk semua unit', function () {
    $wakil = pengguna('wakil_kurikulum', [unit()]);

    expect(fn () => agenda(['tanggal_mulai' => '2026-12-01', 'tanggal_selesai' => '2026-12-01', 'jenis' => 'kegiatan', 'judul' => 'Umum'], $wakil))
        ->toThrow(AuthorizationException::class);
});

it('ustadz tidak boleh membuat agenda', function () {
    expect(fn () => agenda(['tanggal_mulai' => '2026-12-01', 'tanggal_selesai' => '2026-12-01', 'jenis' => 'kegiatan', 'judul' => 'X'], pengguna('ustadz', [unit()])))
        ->toThrow(AuthorizationException::class);
});

it('menentukan hari libur dan hari efektif', function () {
    $tmi = unit('TMI');
    $smk = unit('SMK', 'smk');
    agenda(['tanggal_mulai' => '2026-12-21', 'tanggal_selesai' => '2026-12-31', 'jenis' => 'libur', 'judul' => 'Libur semester']);
    agenda(['tanggal_mulai' => '2026-12-27', 'tanggal_selesai' => '2026-12-27', 'jenis' => 'efektif_khusus', 'judul' => 'Masuk pengganti']);
    agenda(['unit_id' => $smk->id, 'tanggal_mulai' => '2026-12-14', 'tanggal_selesai' => '2026-12-15', 'jenis' => 'libur', 'judul' => 'Libur SMK']);

    $kalender = app(KalenderAkademik::class);
    $tgl = fn (string $d) => CarbonImmutable::parse($d);

    expect($kalender->isLibur($tgl('2026-12-22'), $tmi->id))->toBeTrue()
        ->and($kalender->isLibur($tgl('2026-12-27'), $tmi->id))->toBeFalse()
        ->and($kalender->isLibur($tgl('2026-12-14'), $tmi->id))->toBeFalse()
        ->and($kalender->isLibur($tgl('2026-12-14'), $smk->id))->toBeTrue()
        ->and($kalender->jumlahHariEfektif($tgl('2026-12-14'), $tgl('2026-12-31'), $tmi->id))->toBe(8)
        ->and($kalender->jumlahHariEfektif($tgl('2026-12-14'), $tgl('2026-12-31'), $smk->id))->toBe(6);
});
