<?php

use App\Actions\Santri\BuatSantri;
use App\Actions\Santri\BuatWali;
use App\Actions\Santri\HapusSantri;
use App\Actions\Santri\HubungkanWali;
use App\Actions\Santri\LepasWali;
use App\Actions\Santri\UbahSantri;
use App\Agent\ResultStatus;
use App\Agent\Risk;
use App\Models\AuditLog;
use App\Models\Santri;
use App\Models\Wali;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

const NIK_UJI = '3273012345678901';

function inputSantri(int $unitId, array $tambah = []): array
{
    return [
        'unit_id' => $unitId,
        'nis' => '26001',
        'nama' => 'Ahmad Fauzi',
        'jk' => 'L',
        'tempat_lahir' => 'Bandung',
        'tanggal_lahir' => '2013-05-01',
        ...$tambah,
    ];
}

it('membuat santri dengan NIK terenkripsi dan audit tanpa NIK utuh', function () {
    $unit = unit();
    $admin = pengguna('admin_unit', [$unit]);

    $hasil = jalankan(BuatSantri::class, $admin, inputSantri($unit->id, ['nik' => '3273-0123-4567-8901', 'catatan_kesehatan_terbatas' => 'Asma ringan']));

    expect($hasil->status)->toBe(ResultStatus::Ok)
        ->and(json_encode($hasil->data))->not->toContain(NIK_UJI);

    $santri = Santri::query()->sole();
    $mentah = DB::table('santri')->where('id', $santri->id)->first();

    expect($santri->nik)->toBe(NIK_UJI)
        ->and($mentah->nik)->not->toContain(NIK_UJI)
        ->and($mentah->catatan_kesehatan_terbatas)->not->toContain('Asma')
        ->and($mentah->nik_hash)->toHaveLength(64)
        ->and($santri->nikSamar())->toEndWith('8901')->not->toContain('32730123')
        ->and($santri->uuid)->not->toBeEmpty()
        ->and($santri->kode_unik_bayar)->toBeBetween(1, 99);

    $audit = AuditLog::query()->where('action', 'santri.buat_santri')->sole();
    expect(json_encode($audit->toArray()))->not->toContain(NIK_UJI)->not->toContain('Asma');
});

it('menolak NIK ganda lewat hash tanpa dekripsi', function () {
    $unit = unit();
    $admin = pengguna('admin_unit', [$unit]);
    jalankan(BuatSantri::class, $admin, inputSantri($unit->id, ['nik' => NIK_UJI]));

    expect(fn () => jalankan(BuatSantri::class, $admin, inputSantri($unit->id, ['nis' => '26002', 'nik' => NIK_UJI])))
        ->toThrow(ValidationException::class, 'NIK sudah terdaftar');
});

it('menolak NIS ganda dalam satu unit tetapi boleh di unit lain', function () {
    $a = unit('SMP', 'smp');
    $b = unit('SMK', 'smk');
    $admin = admin();

    jalankan(BuatSantri::class, $admin, inputSantri($a->id));
    jalankan(BuatSantri::class, $admin, inputSantri($b->id));

    expect(fn () => jalankan(BuatSantri::class, $admin, inputSantri($a->id)))->toThrow(ValidationException::class);
    expect(Santri::query()->count())->toBe(2);
});

it('mewajibkan izin lihat_nik untuk menulis NIK', function () {
    $unit = unit();
    $santri = santriUji($unit);
    $kesiswaan = pengguna('wakil_kesiswaan', [$unit]);

    expect(jalankan(UbahSantri::class, $kesiswaan, ['santri_id' => $santri->id, 'nama' => 'Nama Baru'])->status)->toBe(ResultStatus::Ok);
    expect(fn () => jalankan(UbahSantri::class, $kesiswaan, ['santri_id' => $santri->id, 'nik' => NIK_UJI]))
        ->toThrow(AuthorizationException::class);
});

it('membatasi admin unit pada unitnya sendiri', function () {
    $a = unit('SMP', 'smp');
    $b = unit('SMK', 'smk');
    $adminA = pengguna('admin_unit', [$a]);

    expect(fn () => jalankan(BuatSantri::class, $adminA, inputSantri($b->id)))->toThrow(AuthorizationException::class);

    santriUji($b);
    $this->actingAs($adminA);
    expect(Santri::query()->count())->toBe(0);
});

it('ustadz hanya melihat santri di kelas yang ia ampu', function () {
    $unit = unit();
    $kelasA = kelasUji($unit, nama: '7A');
    $kelasB = kelasUji($unit, nama: '7B');
    $ustadz = ustadzUji($unit);
    mapelKelasUji($kelasA, $ustadz);
    santriUji($unit, $kelasA, ['nama' => 'Di Kelas A']);
    santriUji($unit, $kelasB, ['nama' => 'Di Kelas B']);

    $this->actingAs($ustadz->user);

    expect(Santri::query()->pluck('nama')->all())->toBe(['Di Kelas A']);
});

it('menghapus santri salah input secara lunak, R3 ditolak untuk agent', function () {
    $unit = unit();
    $santri = santriUji($unit);

    $agent = jalankan(HapusSantri::class, agentActor(Risk::R2), ['santri_id' => $santri->id, 'alasan' => 'Salah input data']);
    expect($agent->status)->toBe(ResultStatus::Rejected);

    jalankan(HapusSantri::class, admin(), ['santri_id' => $santri->id, 'alasan' => 'Salah input data']);

    expect(Santri::query()->count())->toBe(0)
        ->and(Santri::withTrashed()->count())->toBe(1);
});

it('tidak menghapus santri yang punya riwayat kelas', function () {
    $unit = unit();
    $santri = santriUji($unit, kelasUji($unit));

    expect(fn () => jalankan(HapusSantri::class, admin(), ['santri_id' => $santri->id, 'alasan' => 'Salah input data']))
        ->toThrow(ValidationException::class);
});

it('dry run tidak menyimpan santri', function () {
    $unit = unit();
    $hasil = jalankan(BuatSantri::class, admin(), inputSantri($unit->id), dryRun: true);

    expect($hasil->dryRun)->toBeTrue()
        ->and(Santri::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'santri.buat_santri')->count())->toBe(0);
});

it('agent R1 hanya mengantrekan pembuatan santri (R2 butuh persetujuan)', function () {
    $unit = unit();
    $hasil = jalankan(BuatSantri::class, agentActor(Risk::R1), inputSantri($unit->id));

    expect($hasil->status)->not->toBe(ResultStatus::Ok)
        ->and(Santri::query()->count())->toBe(0);
});

it('menghubungkan satu wali ke kakak-adik dengan satu wali utama', function () {
    $unit = unit();
    $kakak = santriUji($unit);
    $adik = santriUji($unit);
    $admin = pengguna('admin_unit', [$unit]);

    $hasil = jalankan(BuatWali::class, $admin, ['santri_id' => $kakak->id, 'nama' => 'Bapak Fauzi', 'hubungan' => 'ayah', 'phone' => '0812-3456-7890', 'is_utama' => true]);
    $wali = Wali::query()->findOrFail($hasil->data['id']);

    expect($wali->phone)->toBe('6281234567890');

    jalankan(HubungkanWali::class, $admin, ['santri_id' => $adik->id, 'wali_id' => $wali->id, 'hubungan' => 'ayah', 'is_utama' => true]);
    $ibu = Wali::query()->create(['nama' => 'Ibu Fauzi', 'hubungan' => 'ibu']);
    jalankan(HubungkanWali::class, $admin, ['santri_id' => $adik->id, 'wali_id' => $ibu->id, 'hubungan' => 'ibu', 'is_utama' => true]);

    expect($wali->santri()->count())->toBe(2)
        ->and($adik->wali()->wherePivot('is_utama', true)->pluck('nama')->all())->toBe(['Ibu Fauzi']);

    jalankan(LepasWali::class, $admin, ['santri_id' => $adik->id, 'wali_id' => $wali->id]);
    expect($adik->wali()->count())->toBe(1)
        ->and(Wali::query()->whereKey($wali->id)->exists())->toBeTrue();
});
