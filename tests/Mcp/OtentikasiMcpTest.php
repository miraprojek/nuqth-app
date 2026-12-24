<?php

use App\Mcp\Servers\PondokServer;
use App\Mcp\Tools\Santri\SantriCari;
use App\Mcp\Tools\Sistem\SistemWhoami;
use App\Models\AgentLogSesi;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;

/** Panggil JSON-RPC ke POST /mcp. @param array<string, mixed> $params */
function rpcMcp(?string $token, string $method, array $params = [], array $header = []): TestResponse
{
    return test()->withHeaders(array_filter(['Authorization' => $token === null ? null : "Bearer {$token}", 'Accept' => 'application/json, text/event-stream', ...$header]))
        ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]);
}

it('menolak permintaan tanpa token atau dengan token tidak dikenal', function () {
    rpcMcp(null, 'tools/list')->assertStatus(401)->assertJsonPath('error.data.kode', 'tidak_terautentikasi');
    rpcMcp('nqa_palsu', 'tools/list')->assertStatus(401);
    rpcMcp('id|nqt_token_rest_api', 'tools/list')->assertStatus(401);
});

it('menolak token dicabut, kedaluwarsa, IP asing, dan penanggung jawab nonaktif', function () {
    $pj = pengguna('admin_unit', [unit()]);

    [, $dicabut] = tokenAgent($pj, ['dashboard:read'], ['dicabut_pada' => now()]);
    rpcMcp($dicabut, 'tools/list')->assertStatus(401)->assertJsonPath('error.data.kode', 'dicabut');

    [, $lewat] = tokenAgent($pj, ['dashboard:read'], ['kedaluwarsa_pada' => now()->subMinute()]);
    rpcMcp($lewat, 'tools/list')->assertStatus(401)->assertJsonPath('error.data.kode', 'kedaluwarsa');

    [, $ip] = tokenAgent($pj, ['dashboard:read'], ['ip_diizinkan' => ['10.9.9.9']]);
    rpcMcp($ip, 'tools/list')->assertStatus(403)->assertJsonPath('error.data.kode', 'ip_ditolak');

    $nonaktif = pengguna('admin_unit', attributes: ['status' => User::STATUS_NONAKTIF]);
    [, $pjMati] = tokenAgent($nonaktif, ['dashboard:read']);
    rpcMcp($pjMati, 'tools/list')->assertStatus(401)->assertJsonPath('error.data.kode', 'penanggung_jawab_nonaktif');
});

it('hanya mendaftarkan tool sesuai skop token dan tidak pernah tool R3', function () {
    $pj = pengguna('admin_unit', [unit()]);
    [, $polos] = tokenAgent($pj, ['dashboard:read', 'santri:read']);

    rpcMcp($polos, 'initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'uji', 'version' => '1']])->assertOk();
    $nama = collect(rpcMcp($polos, 'tools/list')->assertOk()->json('result.tools'))->pluck('name');

    expect($nama)->toContain('sistem_whoami', 'dasbor_ringkasan', 'santri_cari', 'santri_detail')
        ->not->toContain('tagihan_tunggakan', 'pengumuman_terbitkan', 'agent_undo');
});

it('menjalankan tool R0 lewat HTTP dan mencatat log sesi', function () {
    $pj = pengguna('admin_unit', [unit()]);
    [$token, $polos] = tokenAgent($pj, ['dashboard:read']);

    $res = rpcMcp($polos, 'tools/call', ['name' => 'sistem_whoami', 'arguments' => (object) []])->assertOk();

    expect($res->json('result.structuredContent.status'))->toBe('ok')
        ->and($res->json('result.structuredContent.data.token.awalan'))->toBe($token->awalan)
        ->and(json_encode($res->json()))->not->toContain($polos)
        ->and(AgentLogSesi::query()->where('agent_token_id', $token->id)->where('tool', 'sistem_whoami')->exists())->toBeTrue()
        ->and($token->fresh()->terakhir_dipakai_pada)->not->toBeNull();
});

it('menolak tool di luar skop meski dipanggil langsung', function () {
    $pj = pengguna('admin_unit', [unit()]);
    [$token] = tokenAgent($pj, ['dashboard:read']);
    sebagaiAgent($token);

    PondokServer::tool(SantriCari::class, ['q' => 'a'])->assertNotRegistered();
    PondokServer::tool(SistemWhoami::class)->assertOk()->assertHasNoErrors();
});

it('mengirim seluruh katalog dalam satu halaman dan menyaringnya menurut skop token', function () {
    $pj = admin();
    $daftar = fn (array $skop) => rpcMcp(tokenAgent($pj, $skop)[1], 'tools/list')->assertOk();
    $semua = $daftar(semuaSkopAgent());

    expect($semua->json('result.tools'))->toHaveCount(count(PondokServer::TOOLS))->and($semua->json('result.nextCursor'))->toBeNull();

    foreach (['koperasi:read', 'potensi:read', 'surat_resmi:draft'] as $skop) {
        $harap = collect(PondokServer::TOOLS)->map(fn (string $k) => app($k))->filter(fn ($t): bool => in_array($t->scope(), ['', $skop], true))->map->name()->values()->all();
        expect(collect($daftar([$skop])->json('result.tools'))->pluck('name')->all())->toEqualCanonicalizing($harap);
    }
});

it('membatasi laju per token sehingga beberapa agent di satu IP tidak saling memblokir', function () {
    $pj = admin();
    [$a, $polosA] = tokenAgent($pj, ['dashboard:read']);
    [, $polosB] = tokenAgent($pj, ['dashboard:read']);
    RateLimiter::increment(md5('mcp'.'mcp:'.$a->id), 60, 240);

    rpcMcp($polosA, 'tools/list')->assertStatus(429);
    rpcMcp($polosB, 'tools/list')->assertOk();
});
