<?php

use App\Agent\Channel;
use App\Api\Skop;
use App\Models\AuditLog;
use App\Models\Pengumuman;
use App\Models\Tagihan;
use App\Models\TokenApi;
use App\Models\User;
use App\Models\Wali;
use App\Support\Peran;

/*
| REST API v1 — fondasi (SPEC §12, D-120…D-121): Bearer Sanctum, skop ∩ izin pemilik, Problem Details,
| audit skop sensitif, idempotensi, dry run, tanpa NIK/sandi/token di respons.
*/

/** @param list<string>|null $skop */
it('tanpa token, token salah, atau kedaluwarsa → 401 Problem Details', function () {
    $this->getJson('/api/v1/me')->assertStatus(401)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('kode', 'tidak_terautentikasi')
        ->assertJsonStructure(['type', 'title', 'status', 'detail', 'instance', 'kode']);

    $this->withToken('1|palsu')->getJson('/api/v1/me')->assertStatus(401);

    $admin = pengguna(Peran::SUPER_ADMIN);
    $kedaluwarsa = tokenUji($admin, null, ['expires_at' => now()->subMinute()]);
    $this->withToken($kedaluwarsa)->getJson('/api/v1/me')->assertStatus(401);
});

it('/me menampilkan token & pemilik tanpa membocorkan nilai token atau sandi', function () {
    $admin = pengguna(Peran::SUPER_ADMIN);
    $token = tokenUji($admin, ['santri:read']);

    $r = $this->withToken($token)->getJson('/api/v1/me')->assertOk()
        ->assertJsonPath('data.skop', ['santri:read'])
        ->assertJsonPath('data.pemilik.id', $admin->id);

    $badan = (string) $r->getContent();
    expect($badan)->not->toContain(explode('|', $token)[1])
        ->and($badan)->not->toContain('password')
        ->and(TokenApi::query()->first()?->last_used_at)->not->toBeNull();
});

it('akun nonaktif → 403; IP di luar daftar → 403', function () {
    $u = pengguna(Peran::SUPER_ADMIN);
    $t = tokenUji($u, ['santri:read'], ['ip_diizinkan' => ['10.1.2.0/24']]);

    $this->withToken($t)->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->getJson('/api/v1/me')
        ->assertStatus(403)->assertJsonPath('kode', 'ip_ditolak');
    $this->withToken($t)->withServerVariables(['REMOTE_ADDR' => '10.1.2.77'])->getJson('/api/v1/me')->assertOk();

    $u->forceFill(['status' => User::STATUS_NONAKTIF])->save();
    $this->withToken($t)->withServerVariables(['REMOTE_ADDR' => '10.1.2.77'])->getJson('/api/v1/me')
        ->assertStatus(403)->assertJsonPath('kode', 'akun_nonaktif');
});

it('skop kurang → 403 skop_kurang; skop ada tetapi pemilik tak berizin → 403 tidak_berizin', function () {
    $admin = pengguna(Peran::SUPER_ADMIN);
    $this->withToken(tokenUji($admin, ['keuangan:read']))->getJson('/api/v1/santri')
        ->assertStatus(403)->assertJsonPath('kode', 'skop_kurang')->assertJsonPath('skop_dibutuhkan', ['santri:read']);

    $kasir = pengguna('kasir_koperasi');
    expect($kasir->can('santri.view'))->toBeFalse();
    $this->withToken(tokenUji($kasir, ['santri:read']))->getJson('/api/v1/santri')
        ->assertStatus(403)->assertJsonPath('kode', 'tidak_berizin');

    // Izin efektif = izin pemilik ∩ skop: skop tak pernah memberi wildcard.
    expect(Skop::izinEfektif($admin, ['santri:read']))->not->toContain('*')
        ->and(Skop::izinEfektif($admin, ['santri:read']))->not->toContain('keuangan.view');
});

it('detail santri: NIK hanya 4 digit akhir; kontak wali dimasking tanpa skop sensitif; skop sensitif diaudit', function () {
    $u = unit();
    $santri = santriUji($u, kelasUji($u, taAktif($u)), ['nik' => '3201010101010009']);
    $wali = Wali::query()->create(['nama' => 'Bapak Uji', 'hubungan' => 'ayah', 'phone' => '+6281234567890', 'email' => 'bapak.uji@contoh.test']);
    $santri->wali()->attach($wali->id, ['hubungan' => 'ayah', 'is_utama' => true]);
    $admin = pengguna(Peran::SUPER_ADMIN);

    $biasa = $this->withToken(tokenUji($admin, ['santri:read']))->getJson("/api/v1/santri/{$santri->id}")->assertOk()
        ->assertJsonPath('data.nik_akhir', '0009')->assertJsonPath('data.wali.0.kontak_dimasking', true);
    expect((string) $biasa->getContent())->not->toContain('3201010101010009')->not->toContain('81234567890')->not->toContain('bapak.uji@');
    expect(AuditLog::query()->where('action', 'api.akses_sensitif')->count())->toBe(0);

    $this->withToken(tokenUji($admin, ['santri:read', 'wali:read_contact']))->getJson("/api/v1/santri/{$santri->id}")->assertOk()
        ->assertJsonPath('data.wali.0.phone', '+6281234567890')->assertJsonPath('data.wali.0.kontak_dimasking', false);

    $log = AuditLog::query()->where('action', 'api.akses_sensitif')->sole();
    expect($log->channel)->toBe(Channel::Api)
        ->and($log->meta['skop'])->toBe(['wali:read_contact'])
        ->and($log->meta['api_token_id'])->toBeInt();
});

it('daftar memakai cursor pagination dan menolak per_page di luar 1–100', function () {
    $u = unit();
    $k = kelasUji($u, taAktif($u));
    foreach (range(1, 3) as $_) {
        santriUji($u, $k);
    }
    $t = tokenUji(pengguna(Peran::SUPER_ADMIN), ['santri:read']);

    $r1 = $this->withToken($t)->getJson('/api/v1/santri?per_page=2')->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonStructure(['data', 'meta' => ['per_page', 'next_cursor', 'prev_cursor'], 'links' => ['next', 'prev']]);
    $this->withToken($t)->getJson('/api/v1/santri?per_page=2&cursor='.$r1->json('meta.next_cursor'))->assertOk()->assertJsonCount(1, 'data');
    $this->withToken($t)->getJson('/api/v1/santri?per_page=500')->assertStatus(422)->assertJsonPath('kode', 'validasi');
    $this->withToken($t)->getJson('/api/v1/tidak-ada')->assertStatus(404)->assertHeader('Content-Type', 'application/problem+json');
});

it('tulis lewat API: validasi 422 + errors, dry_run tanpa efek, audit kanal api dengan api_token_id', function () {
    $admin = pengguna(Peran::SUPER_ADMIN);
    $t = tokenUji($admin, ['pengumuman:draft']);
    $badan = ['judul' => 'Libur', 'isi' => 'Libur semester mulai Senin.', 'target' => ['peran' => ['wali_santri']], 'kanal' => ['inapp']];

    $this->withToken($t)->postJson('/api/v1/pengumuman', ['judul' => ''])->assertStatus(422)
        ->assertJsonPath('kode', 'validasi')->assertJsonStructure(['errors' => ['judul']]);

    $this->withToken($t)->postJson('/api/v1/pengumuman?dry_run=1', $badan)->assertOk()->assertJsonPath('dry_run', true);
    expect(Pengumuman::query()->count())->toBe(0);

    $this->withToken($t)->postJson('/api/v1/pengumuman', $badan)->assertCreated()
        ->assertJsonPath('data.judul', 'Libur')->assertJsonPath('data.status', 'draf');

    $log = AuditLog::query()->where('action', 'like', '%pengumuman%')->latest('id')->firstOrFail();
    expect($log->channel)->toBe(Channel::Api)->and($log->meta['api_token_id'])->toBe(TokenApi::query()->value('id'));
});

it('Idempotency-Key: wajib → 428; ulang identik diputar ulang; kunci sama badan beda → 422', function () {
    $admin = pengguna(Peran::SUPER_ADMIN);
    $t = tokenUji($admin, ['pengumuman:draft', 'pesan:send']);
    $badan = ['judul' => 'Rapat', 'isi' => 'Rapat wali kelas.', 'target' => ['peran' => ['ustadz']], 'kanal' => ['inapp']];

    $this->withToken($t)->postJson('/api/v1/pesan', ['pesan_thread_id' => 1, 'isi' => 'x'])
        ->assertStatus(428)->assertJsonPath('kode', 'kunci_idempotensi_wajib');

    $a = $this->withToken($t)->withHeader('Idempotency-Key', 'kunci-001')->postJson('/api/v1/pengumuman', $badan)->assertCreated();
    $b = $this->withToken($t)->withHeader('Idempotency-Key', 'kunci-001')->postJson('/api/v1/pengumuman', $badan)->assertCreated()
        ->assertHeader('Idempotency-Replayed', 'true');
    expect($b->json('data.id'))->toBe($a->json('data.id'))->and(Pengumuman::query()->count())->toBe(1);

    $this->withToken($t)->withHeader('Idempotency-Key', 'kunci-001')->postJson('/api/v1/pengumuman', [...$badan, 'judul' => 'Lain'])
        ->assertStatus(422)->assertJsonPath('kode', 'kunci_dipakai_ulang');

    // Kunci terikat per token: token lain boleh memakai kunci yang sama.
    $t2 = tokenUji($admin, ['pengumuman:draft']);
    $this->withToken($t2)->withHeader('Idempotency-Key', 'kunci-001')->postJson('/api/v1/pengumuman', $badan)->assertCreated();
    expect(Pengumuman::query()->count())->toBe(2);
});

it('pratinjau tagihan massal selalu dry run (menerbitkan tagihan tetap di panel)', function () {
    $t = tokenUji(pengguna(Peran::SUPER_ADMIN), ['tagihan:draft']);
    $this->withToken($t)->postJson('/api/v1/tagihan/pratinjau', [])->assertStatus(422);
    expect(Tagihan::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('batas laju per token → 429 dengan Problem Details', function () {
    config(['nuqth.api.batas_per_menit' => 2]);
    $t = tokenUji(pengguna(Peran::SUPER_ADMIN), ['sistem:read']);

    $this->withToken($t)->getJson('/api/v1/sistem/status')->assertOk();
    $this->withToken($t)->getJson('/api/v1/sistem/status')->assertOk();
    $this->withToken($t)->getJson('/api/v1/sistem/status')->assertStatus(429)->assertJsonPath('kode', 'terlalu_banyak');
});
