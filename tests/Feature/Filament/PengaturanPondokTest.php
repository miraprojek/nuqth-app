<?php

use App\Actions\Sistem\UbahPengaturan;
use App\Filament\Pages\PengaturanPondok;
use App\Models\AuditLog;
use App\Models\Yayasan;
use App\Queries\IdentitasPondok;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function lengkapiIdentitas(): void
{
    $s = app(Settings::class);
    $s->set('pondok.nama', 'Pondok Pesantren Nuqth');
    $s->set('pondok.logo', 'pondok/logo.png');
    $s->set('pondok.alamat', 'Jl. Pesantren No. 1');
    $s->set('pondok.kota_ttd', 'Ponorogo');
    $s->set('pondok.telepon', '6281234567890');
    $s->set('pondok.email', 'info@nuqth.test');
    Yayasan::current()->update(['nama' => 'Yayasan Nuqth']);
}

it('menyimpan pengaturan bertab, unggah logo, rekening, dan yayasan dengan audit', function () {
    Storage::fake('public');
    $this->actingAs(admin());

    Livewire::test(PengaturanPondok::class)
        ->fillForm([
            'pondok.nama' => 'Pondok Pesantren Nuqth',
            'pondok.status' => 'swasta',
            'pondok.logo' => UploadedFile::fake()->image('logo.png', 200, 200),
            'pondok.telepon' => '0812 3456 7890',
            'pondok.rekening' => [['jenis' => 'bank', 'nama' => 'BSI', 'nomor' => '7123456789', 'atas_nama' => 'Yayasan Nuqth']],
            'yayasan.nama' => 'Yayasan Nuqth',
            'istilah.ustadz' => 'Guru',
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Pengaturan disimpan');

    $logo = pengaturan('pondok.logo');

    expect(pengaturan('pondok.nama'))->toBe('Pondok Pesantren Nuqth')
        ->and($logo)->toStartWith('pondok/')
        ->and(pengaturan('pondok.telepon'))->toBe('6281234567890')
        ->and(pengaturan('pondok.rekening'))->toHaveCount(1)
        ->and(istilah('ustadz'))->toBe('Guru')
        ->and(Yayasan::current()->nama)->toBe('Yayasan Nuqth')
        ->and(AuditLog::query()->where('action', 'sistem.ubah_pengaturan')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'organisasi.ubah_yayasan')->exists())->toBeTrue();

    Storage::disk('public')->assertExists($logo);
});

it('menolak lebih dari empat logo sponsor kartu', function () {
    expect(fn () => jalankan(UbahPengaturan::class, admin(), ['values' => ['pondok' => ['sponsor_kartu' => ['a', 'b', 'c', 'd', 'e']]]]))
        ->toThrow(ValidationException::class);
});

it('mudir hanya bisa melihat Pengaturan Pondok tanpa menyimpan', function () {
    $this->actingAs(pengguna('mudir', attributes: ['app_authentication_secret' => 'JBSWY3DPEHPK3PXP']));

    $this->get('/admin/pengaturan-pondok')->assertOk();

    Livewire::test(PengaturanPondok::class)
        ->assertFormFieldIsDisabled('pondok.nama')
        ->call('save')
        ->assertForbidden();
});

it('menampilkan banner identitas belum lengkap bagi pengelola pengaturan', function () {
    $this->actingAs(admin())
        ->get('/admin')
        ->assertSee('Identitas pondok belum lengkap')
        ->assertSee('Lengkapi: Nama pondok, Logo');
});

it('menyembunyikan banner setelah identitas lengkap', function () {
    lengkapiIdentitas();

    $this->actingAs(admin())->get('/admin')->assertDontSee('Identitas pondok belum lengkap');
});

it('tidak menampilkan banner untuk peran tanpa izin mengubah pengaturan', function () {
    $this->actingAs(pengguna('ustadz', [unit()]))->get('/admin')->assertOk()->assertDontSee('Identitas pondok belum lengkap');
});

it('nama pondok bawaan dihitung belum diisi', function () {
    expect(app(IdentitasPondok::class)->belumLengkap())->toContain('Nama pondok');
});
