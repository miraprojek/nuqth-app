<?php

use App\Actions\Kepegawaian\BuatPegawai;
use App\Actions\Kepegawaian\UbahPegawai;
use App\Actions\Kepegawaian\UbahStatusPegawai;
use App\Models\AuditLog;
use App\Models\Pegawai;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

it('membuat pegawai sekaligus akun berperan ustadz yang wajib ganti sandi', function () {
    $unit = unit();
    $admin = pengguna('admin_unit', [$unit]);

    $hasil = jalankan(BuatPegawai::class, $admin, [
        'name' => 'Ust. Hasan',
        'email' => 'hasan@nuqth.test',
        'phone' => '081311112222',
        'unit_id' => $unit->id,
        'jenis' => 'ustadz',
        'status_kepegawaian' => 'tetap',
        'niy' => 'NIY-001',
    ]);

    $pegawai = Pegawai::query()->findOrFail($hasil->data['id']);
    $user = User::query()->findOrFail($pegawai->user_id);

    expect($user->hasRole('ustadz'))->toBeTrue()
        ->and($user->wajib_ganti_sandi)->toBeTrue()
        ->and($user->phone)->toBe('6281311112222')
        ->and($user->units()->pluck('units.id')->all())->toBe([$unit->id]);
});

it('mengenkripsi rekening dan NIK pegawai, tidak tercatat utuh di audit', function () {
    $unit = unit();
    $bendahara = pengguna('super_admin');

    jalankan(BuatPegawai::class, $bendahara, [
        'name' => 'Bu Siti',
        'email' => 'siti@nuqth.test',
        'unit_id' => $unit->id,
        'jenis' => 'tendik',
        'status_kepegawaian' => 'honorer',
        'nik' => '3273019876543210',
        'rekening' => ['bank' => 'BSI', 'nomor' => '7123456789', 'atas_nama' => 'Siti'],
    ]);

    $pegawai = Pegawai::query()->sole();
    $mentah = DB::table('pegawai')->where('id', $pegawai->id)->first();

    expect($pegawai->rekening['nomor'])->toBe('7123456789')
        ->and($mentah->rekening)->not->toContain('7123456789')
        ->and($mentah->nik)->not->toContain('3273019876543210')
        ->and($pegawai->rekeningSamar())->toContain('6789')->not->toContain('7123456789');

    expect(json_encode(AuditLog::query()->get()->toArray()))
        ->not->toContain('7123456789')
        ->not->toContain('3273019876543210');
});

it('menolak penulisan rekening tanpa izin lihat_rekening', function () {
    $unit = unit();
    $admin = pengguna('admin_unit', [$unit]);
    $pegawai = ustadzUji($unit);

    expect(fn () => jalankan(UbahPegawai::class, $admin, [
        'pegawai_id' => $pegawai->id,
        'rekening' => ['bank' => 'BSI', 'nomor' => '7123456789', 'atas_nama' => 'X'],
    ]))->toThrow(AuthorizationException::class);

    expect(jalankan(UbahPegawai::class, $admin, ['pegawai_id' => $pegawai->id, 'niy' => 'NIY-9'])->isOk())->toBeTrue()
        ->and($pegawai->fresh()?->niy)->toBe('NIY-9');
});

it('menonaktifkan pegawai sekaligus akunnya', function () {
    $unit = unit();
    $pegawai = ustadzUji($unit);

    jalankan(UbahStatusPegawai::class, admin(), ['pegawai_id' => $pegawai->id, 'is_aktif' => false]);

    expect($pegawai->fresh()?->is_aktif)->toBeFalse()
        ->and($pegawai->user->fresh()?->status)->toBe(User::STATUS_NONAKTIF);
});
