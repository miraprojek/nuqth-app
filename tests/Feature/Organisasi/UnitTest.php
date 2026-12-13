<?php

use App\Actions\Akademik\AktifkanTahunAjaran;
use App\Actions\Akademik\BuatTahunAjaran;
use App\Actions\Organisasi\BuatUnit;
use App\Actions\Organisasi\HapusUnit;
use App\Actions\Organisasi\UbahUnit;
use App\Actions\Organisasi\UbahYayasan;
use App\Agent\ResultStatus;
use App\Agent\Risk;
use App\Models\AuditLog;
use App\Models\Unit;
use App\Models\Yayasan;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

it('membuat unit dan mencatat audit R3', function () {
    $admin = admin();

    $result = jalankan(BuatUnit::class, $admin, ['kode' => 'SMP', 'nama' => 'SMP Nuqth', 'jenjang' => 'smp', 'npsn' => '12345678']);

    expect($result->isOk())->toBeTrue();

    $unit = Unit::query()->where('kode', 'SMP')->sole();
    expect($unit->created_by)->toBe($admin->id);

    $log = AuditLog::query()->where('action', 'organisasi.buat_unit')->sole();
    expect($log->risk)->toBe(Risk::R3)->and($log->after['kode'])->toBe('SMP');
});

it('menolak kode unit ganda dan NPSN tidak valid', function () {
    unit('TMI');

    expect(fn () => jalankan(BuatUnit::class, admin(), ['kode' => 'TMI', 'nama' => 'X', 'jenjang' => 'tmi', 'npsn' => '12']))
        ->toThrow(ValidationException::class);
});

it('menolak pembuatan unit oleh admin unit', function () {
    expect(fn () => jalankan(BuatUnit::class, pengguna('admin_unit', [unit()]), ['kode' => 'SMK', 'nama' => 'SMK', 'jenjang' => 'smk']))
        ->toThrow(AuthorizationException::class);
});

it('mengubah unit dan mencatat hanya kolom yang berubah', function () {
    $unit = unit();

    jalankan(UbahUnit::class, admin(), ['unit_id' => $unit->id, 'nama' => 'TMI Putra', 'kode' => 'TMI']);

    $log = AuditLog::query()->where('action', 'organisasi.ubah_unit')->sole();
    expect($unit->fresh()->nama)->toBe('TMI Putra')
        ->and($log->before)->toBe(['nama' => 'Unit TMI'])
        ->and($log->after)->toBe(['nama' => 'TMI Putra']);
});

it('menghapus unit secara soft delete, tetapi menolak bila masih ada tahun ajaran aktif', function () {
    $admin = admin();
    $unit = unit();
    $ta = jalankan(BuatTahunAjaran::class, $admin, ['unit_id' => $unit->id, 'nama' => '2026/2027', 'mulai' => '2026-07-13', 'selesai' => '2027-06-30']);
    jalankan(AktifkanTahunAjaran::class, $admin, ['tahun_ajaran_id' => $ta->data['id']]);

    expect(fn () => jalankan(HapusUnit::class, $admin, ['unit_id' => $unit->id]))->toThrow(ValidationException::class);

    $lain = unit('SMK', 'smk');
    jalankan(HapusUnit::class, $admin, ['unit_id' => $lain->id]);

    expect(Unit::query()->find($lain->id))->toBeNull()
        ->and(Unit::withTrashed()->find($lain->id)?->trashed())->toBeTrue();
});

it('menolak aksi R3 unit dari agent', function () {
    $result = jalankan(BuatUnit::class, agentActor(Risk::R1), ['kode' => 'SMP', 'nama' => 'SMP', 'jenjang' => 'smp']);

    expect($result->status)->toBe(ResultStatus::Rejected)
        ->and(Unit::count())->toBe(0);
});

it('dry run tidak menyimpan unit maupun audit', function () {
    $result = jalankan(BuatUnit::class, admin(), ['kode' => 'SMP', 'nama' => 'SMP', 'jenjang' => 'smp'], dryRun: true);

    expect($result->dryRun)->toBeTrue()
        ->and(Unit::count())->toBe(0)
        ->and(AuditLog::count())->toBe(0);
});

it('membatasi daftar unit sesuai penugasan admin unit', function () {
    $tmi = unit('TMI');
    $smk = unit('SMK', 'smk');

    $this->actingAs(pengguna('admin_unit', [$tmi]));

    expect(Unit::query()->pluck('kode')->all())->toBe(['TMI']);

    $this->get("/admin/unit-pendidikan/{$smk->id}/ubah")->assertNotFound();
});

it('memperlihatkan semua unit untuk peran dengan akses semua unit', function () {
    unit('TMI');
    unit('SMK', 'smk');

    $this->actingAs(pengguna('mudir'));

    expect(Unit::query()->count())->toBe(2);
});

it('mengubah identitas yayasan', function () {
    jalankan(UbahYayasan::class, admin(), ['nama' => 'Yayasan Nuqth', 'npwp' => '01.234.567.8-901.000']);

    expect(Yayasan::current()->nama)->toBe('Yayasan Nuqth')
        ->and(AuditLog::query()->where('action', 'organisasi.ubah_yayasan')->exists())->toBeTrue();
});

it('halaman ubah unit dapat dibuka untuk unit dalam cakupan', function () {
    $tmi = unit('TMI');

    $this->actingAs(pengguna('admin_unit', [$tmi]))->get("/admin/unit-pendidikan/{$tmi->id}/ubah")->assertForbidden();
    $this->actingAs(admin())->get("/admin/unit-pendidikan/{$tmi->id}/ubah")->assertOk();
});
