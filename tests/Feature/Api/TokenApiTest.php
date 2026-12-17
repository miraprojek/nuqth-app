<?php

use App\Actions\Sistem\Integrasi\BuatTokenApi;
use App\Actions\Sistem\Integrasi\CabutSemuaTokenApi;
use App\Actions\Sistem\Integrasi\CabutTokenApi;
use App\Actions\Sistem\Integrasi\PerpanjangTokenApi;
use App\Agent\Risk;
use App\Filament\Resources\TokenApi\Pages\ManageTokenApi;
use App\Models\AuditLog;
use App\Models\TokenApi;
use App\Support\Peran;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Pengelolaan token API (D-120): R3, tampil sekali, tersimpan sebagai hash, maks 90 hari, hanya akun staf.
*/

it('buat token: nilai tampil sekali, tersimpan hash, audit tanpa nilai token', function () {
    $admin = pengguna(Peran::SUPER_ADMIN);
    $pemilik = pengguna('bendahara');

    $hasil = jalankan(BuatTokenApi::class, $admin, [
        'user_id' => $pemilik->id, 'nama' => 'n8n tagihan', 'skop' => ['keuangan:read', 'notifikasi:poll'], 'berlaku_hari' => 30,
        'ip_diizinkan' => '10.0.0.0/24, 203.0.113.5', 'catatan' => 'Server n8n kantor',
    ]);

    expect($hasil->status->value)->toBe('ok');
    $nilai = (string) $hasil->data['token'];
    $token = TokenApi::query()->sole();
    expect($nilai)->toMatch('/^\d+\|nqt_[A-Za-z0-9]{40}[a-f0-9]{8}$/'); // awalan nqt_ + checksum CRC32 (pemindai rahasia)
    expect($token->token)->toBe(hash('sha256', explode('|', $nilai)[1]))
        ->and($token->ip_diizinkan)->toBe(['10.0.0.0/24', '203.0.113.5'])
        ->and($token->created_by)->toBe($admin->id)
        ->and($token->expires_at->isFuture())->toBeTrue();
    expect(json_encode(AuditLog::query()->latest('id')->first()?->toArray()))->not->toContain(explode('|', $nilai)[1]);
    expect($hasil->warnings)->not->toBeEmpty(); // bendahara tidak punya izin api.poll

    $this->withToken($nilai)->withServerVariables(['REMOTE_ADDR' => '10.0.0.8'])->getJson('/api/v1/me')->assertOk();
});

it('menolak pemilik santri/wali, masa berlaku > 90 hari, skop tak dikenal, IP tidak valid', function () {
    $admin = pengguna(Peran::SUPER_ADMIN);
    $wali = pengguna('wali_santri');

    expect(fn () => jalankan(BuatTokenApi::class, $admin, ['user_id' => $wali->id, 'nama' => 'Token wali', 'skop' => ['santri:read'], 'berlaku_hari' => 10]))
        ->toThrow(ValidationException::class, 'akun staf');
    expect(fn () => jalankan(BuatTokenApi::class, $admin, ['user_id' => $admin->id, 'nama' => 'xyz', 'skop' => ['santri:read'], 'berlaku_hari' => 91]))
        ->toThrow(ValidationException::class);
    expect(fn () => jalankan(BuatTokenApi::class, $admin, ['user_id' => $admin->id, 'nama' => 'xyz', 'skop' => ['semua:tulis'], 'berlaku_hari' => 10]))
        ->toThrow(ValidationException::class);
    expect(fn () => jalankan(BuatTokenApi::class, $admin, ['user_id' => $admin->id, 'nama' => 'xyz', 'skop' => ['santri:read'], 'berlaku_hari' => 10, 'ip_diizinkan' => ['999.1.1.1']]))
        ->toThrow(ValidationException::class);
    expect(TokenApi::query()->count())->toBe(0);
});

it('AI agent tidak bisa membuat token (R3)', function () {
    $hasil = jalankan(BuatTokenApi::class, agentActor(Risk::R2), ['user_id' => pengguna(Peran::SUPER_ADMIN)->id, 'nama' => 'agen', 'skop' => ['santri:read'], 'berlaku_hari' => 10]);
    expect($hasil->status->value)->not->toBe('ok')->and(TokenApi::query()->count())->toBe(0);
});

it('cabut, perpanjang, dan cabut semua', function () {
    $admin = pengguna(Peran::SUPER_ADMIN);
    $t1 = tokenUji($admin, ['sistem:read']);
    tokenUji($admin, ['sistem:read']);
    $id = TokenApi::query()->orderBy('id')->value('id');

    expect(jalankan(PerpanjangTokenApi::class, $admin, ['token_id' => $id, 'berlaku_hari' => 60])->status->value)->toBe('ok');
    expect(TokenApi::query()->find($id)?->expires_at->greaterThan(now()->addDays(59)))->toBeTrue();

    expect(jalankan(CabutTokenApi::class, $admin, ['token_id' => $id])->status->value)->toBe('ok');
    $this->withToken($t1)->getJson('/api/v1/me')->assertStatus(401);

    expect(fn () => jalankan(CabutSemuaTokenApi::class, $admin, ['konfirmasi' => 'ya']))->toThrow(ValidationException::class);
    expect(jalankan(CabutSemuaTokenApi::class, $admin, ['konfirmasi' => 'CABUT SEMUA'])->data['jumlah'])->toBe(1)
        ->and(TokenApi::query()->count())->toBe(0);
});

it('halaman Token API: hanya pemegang izin; token baru tampil sekali di modal', function () {
    $admin = admin();
    masukSebagai($admin);

    Livewire::test(ManageTokenApi::class)
        ->callAction('buat', ['nama' => 'Integrasi uji', 'user_id' => $admin->id, 'skop' => ['sistem:read'], 'berlaku_hari' => 30])
        ->assertActionMounted('rahasia')
        ->assertSet('rahasia', fn (string $v): bool => str_contains($v, '|'));
    expect(TokenApi::query()->count())->toBe(1);

    masukSebagai(pengguna('ustadz'));
    $this->get('/admin/sistem/token-api')->assertForbidden();
});
