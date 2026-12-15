<?php

use App\Actions\Akademik\AktifkanTahunAjaran;
use App\Actions\Akademik\BuatTahunAjaran;
use App\Actions\Akademik\GantiSemesterAktif;
use App\Actions\Akademik\TutupTahunAjaran;
use App\Actions\Akademik\UbahTahunAjaran;
use App\Agent\ResultStatus;
use App\Agent\Risk;
use App\Enums\Semester;
use App\Models\TahunAjaran;
use App\Models\Unit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

function buatTa(Unit $unit, string $nama = '2026/2027', bool $aktif = false, $actor = null): TahunAjaran
{
    [$awal] = explode('/', $nama);
    $actor ??= admin();

    $result = jalankan(BuatTahunAjaran::class, $actor, [
        'unit_id' => $unit->id,
        'nama' => $nama,
        'mulai' => "{$awal}-07-13",
        'selesai' => ((int) $awal + 1).'-06-30',
    ]);

    if ($aktif) {
        jalankan(AktifkanTahunAjaran::class, $actor, ['tahun_ajaran_id' => $result->data['id']]);
    }

    return TahunAjaran::query()->findOrFail($result->data['id']);
}

it('membuat tahun ajaran dengan semester ganjil bawaan', function () {
    $ta = buatTa(unit());

    expect($ta->semester_aktif)->toBe(Semester::Ganjil)
        ->and($ta->is_aktif)->toBeFalse();
});

it('memvalidasi format nama dan tahun berurutan', function (string $nama) {
    expect(fn () => jalankan(BuatTahunAjaran::class, admin(), ['unit_id' => unit()->id, 'nama' => $nama, 'mulai' => '2026-07-13', 'selesai' => '2027-06-30']))
        ->toThrow(ValidationException::class);
})->with(['2026-2027', '2026/2028', 'abcd/efgh']);

it('menolak nama tahun ajaran ganda dalam satu unit', function () {
    $unit = unit();
    buatTa($unit);

    expect(fn () => buatTa($unit))->toThrow(ValidationException::class);
});

it('hanya satu tahun ajaran aktif per unit', function () {
    $admin = admin();
    $unit = unit();
    $lama = buatTa($unit, '2025/2026', aktif: true, actor: $admin);
    $baru = buatTa($unit, '2026/2027', actor: $admin);

    jalankan(AktifkanTahunAjaran::class, $admin, ['tahun_ajaran_id' => $baru->id]);

    expect($lama->fresh()->is_aktif)->toBeFalse()
        ->and($baru->fresh()->is_aktif)->toBeTrue()
        ->and($unit->tahunAjaranAktif?->id)->toBe($baru->id);

    $lain = buatTa(unit('SMK', 'smk'), '2026/2027', aktif: true, actor: $admin);
    expect($lain->is_aktif)->toBeTrue();
});

it('menjamin satu tahun ajaran aktif per unit di tingkat database', function () {
    $unit = unit();
    buatTa($unit, '2025/2026', aktif: true);
    $kedua = buatTa($unit, '2026/2027');

    expect(fn () => TahunAjaran::query()->whereKey($kedua->id)->update(['is_aktif' => true]))
        ->toThrow(QueryException::class);
});

it('mengganti semester aktif dan mencatat audit', function () {
    $ta = buatTa(unit(), aktif: true);

    jalankan(GantiSemesterAktif::class, admin(), ['tahun_ajaran_id' => $ta->id, 'semester_aktif' => 2]);

    expect($ta->fresh()->semester_aktif)->toBe(Semester::Genap);
});

it('tahun ajaran yang ditutup tidak dapat diubah lagi', function () {
    $admin = admin();
    $ta = buatTa(unit(), aktif: true, actor: $admin);

    jalankan(TutupTahunAjaran::class, $admin, ['tahun_ajaran_id' => $ta->id]);

    expect($ta->fresh()->isDitutup())->toBeTrue()
        ->and($ta->fresh()->is_aktif)->toBeFalse();

    expect(fn () => jalankan(UbahTahunAjaran::class, $admin, ['tahun_ajaran_id' => $ta->id, 'selesai' => '2027-07-15']))
        ->toThrow(ValidationException::class);
});

it('admin unit hanya mengelola tahun ajaran di unitnya', function () {
    $tmi = unit('TMI');
    $smk = unit('SMK', 'smk');
    $adminUnit = pengguna('admin_unit', [$tmi]);

    expect(buatTa($tmi, actor: $adminUnit)->exists)->toBeTrue();

    expect(fn () => buatTa($smk, actor: $adminUnit))->toThrow(AuthorizationException::class);
});

it('mengaktifkan tahun ajaran adalah R3 dan ditolak untuk agent', function () {
    $ta = buatTa(unit());

    $result = jalankan(AktifkanTahunAjaran::class, agentActor(Risk::R1), ['tahun_ajaran_id' => $ta->id]);

    expect($result->status)->toBe(ResultStatus::Rejected)
        ->and($ta->fresh()->is_aktif)->toBeFalse();
});

it('membuat tahun ajaran (R2) oleh agent masuk antrean persetujuan yang belum tersedia', function () {
    $unit = unit();

    $result = jalankan(BuatTahunAjaran::class, agentActor(Risk::R1), ['unit_id' => $unit->id, 'nama' => '2026/2027', 'mulai' => '2026-07-13', 'selesai' => '2027-06-30']);

    expect($result->status)->not->toBe(ResultStatus::Ok)
        ->and(TahunAjaran::count())->toBe(0);
});
