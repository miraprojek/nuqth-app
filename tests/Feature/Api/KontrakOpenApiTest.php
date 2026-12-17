<?php

use App\Api\Dokumentasi\SpesifikasiOpenApi;
use App\Api\Katalog;
use App\Api\Skop;
use App\Models\Santri;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/*
| Tes kontrak (SPEC §17 Fase 11: "tes kontrak lulus", D-124): rute = Katalog, dokumen OpenAPI 3.1 utuh,
| dan setiap respons endpoint GET atas data demo cocok dengan skema yang didokumentasikan.
*/

/**
 * Validator JSON Schema ringkas (subset yang dipakai dokumen ini).
 *
 * @param  array<string, mixed>  $skema
 * @param  array<string, mixed>  $komponen
 * @return list<string>
 */
function cocokSkema(mixed $nilai, array $skema, array $komponen, string $jalur = '$'): array
{
    if (isset($skema['$ref'])) {
        $nama = substr((string) $skema['$ref'], strlen('#/components/schemas/'));

        return isset($komponen[$nama]) ? cocokSkema($nilai, $komponen[$nama], $komponen, $jalur) : ["{$jalur}: \$ref {$nama} tidak ada"];
    }

    if (isset($skema['oneOf'])) {
        foreach ($skema['oneOf'] as $pilihan) {
            if (cocokSkema($nilai, $pilihan, $komponen, $jalur) === []) {
                return [];
            }
        }

        return ["{$jalur}: tidak cocok dengan oneOf"];
    }

    if (array_key_exists('const', $skema) && $nilai !== $skema['const']) {
        return ["{$jalur}: harus ".json_encode($skema['const'])];
    }

    $tipe = (array) ($skema['type'] ?? []);
    if ($tipe !== []) {
        $sesuai = false;
        foreach ($tipe as $t) {
            $sesuai = $sesuai || match ($t) {
                'null' => $nilai === null,
                'string' => is_string($nilai),
                'integer' => is_int($nilai),
                'number' => is_int($nilai) || is_float($nilai),
                'boolean' => is_bool($nilai),
                'array' => is_array($nilai) && array_is_list($nilai),
                'object' => is_array($nilai) && ($nilai === [] || ! array_is_list($nilai)),
                default => true,
            };
        }
        if (! $sesuai) {
            return ["{$jalur}: tipe ".get_debug_type($nilai).' bukan '.implode('|', $tipe)];
        }
    }

    if ($nilai === null) {
        return [];
    }

    $galat = [];

    if (isset($skema['enum']) && ! in_array($nilai, $skema['enum'], true)) {
        $galat[] = "{$jalur}: ".json_encode($nilai).' di luar enum';
    }
    if (is_string($nilai) && ($skema['format'] ?? null) === 'date' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) !== 1) {
        $galat[] = "{$jalur}: bukan tanggal Y-m-d";
    }
    if (is_string($nilai) && ($skema['format'] ?? null) === 'date-time' && strtotime($nilai) === false) {
        $galat[] = "{$jalur}: bukan date-time";
    }

    if (is_array($nilai) && array_is_list($nilai) && isset($skema['items'])) {
        foreach ($nilai as $i => $item) {
            $galat = [...$galat, ...cocokSkema($item, $skema['items'], $komponen, "{$jalur}[{$i}]")];
        }
    }

    if (is_array($nilai) && isset($skema['properties'])) {
        foreach ((array) ($skema['required'] ?? []) as $wajib) {
            if (! array_key_exists($wajib, $nilai)) {
                $galat[] = "{$jalur}.{$wajib}: wajib ada";
            }
        }
        foreach ($nilai as $k => $v) {
            if (isset($skema['properties'][$k])) {
                $galat = [...$galat, ...cocokSkema($v, $skema['properties'][$k], $komponen, "{$jalur}.{$k}")];
            } elseif (($skema['additionalProperties'] ?? true) === false) {
                $galat[] = "{$jalur}.{$k}: kolom tidak terdokumentasi";
            }
        }
    }

    return $galat;
}

it('rute /api/v1 persis sama dengan Katalog, dan dokumen OpenAPI 3.1 lengkap', function () {
    $rute = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r): bool => str_starts_with($r->uri(), 'api/v1/'))
        ->map(fn ($r): string => collect($r->methods())->reject(fn (string $m): bool => $m === 'HEAD')->first().' '.substr($r->uri(), 7))
        ->sort()->values()->all();
    $katalog = collect(Katalog::semua())->map(fn ($e): string => $e->metode.' '.$e->jalur)->sort()->values()->all();
    expect($rute)->toBe($katalog);

    $spek = SpesifikasiOpenApi::bangun();
    expect($spek['openapi'])->toBe('3.1.0')
        ->and(collect($spek['paths'])->flatten(1)->count())->toBe(count(Katalog::semua()));

    $operationId = [];
    foreach (Katalog::semua() as $e) {
        $op = $spek['paths']['/'.$e->jalur][strtolower($e->metode)];
        $operationId[] = $op['operationId'];
        expect($e->skop === null || Skop::ada($e->skop))->toBeTrue("skop {$e->skop} tidak terdaftar")
            ->and($e->skema === null || isset($spek['components']['schemas'][$e->skema]))->toBeTrue("skema {$e->skema} tidak ada");
        if ($e->metode !== 'GET') {
            $badan = $op['requestBody']['content']['application/json']['schema'];
            expect($badan['type'])->toBe('object');
            if ($e->action !== null) {
                expect($badan['properties'] ?? [])->not->toBeEmpty("badan {$e->nama} kosong");
                foreach ($e->badanKecuali as $k) {
                    expect(array_key_exists($k, $badan['properties'] ?? []))->toBeFalse("{$e->nama}: {$k} bocor ke badan");
                }
            }
        }
        if ($e->idempoten) {
            expect(collect($op['parameters'])->firstWhere('name', 'Idempotency-Key')['required'])->toBeTrue();
        }
    }
    expect(array_unique($operationId))->toHaveCount(count($operationId));

    // Semua $ref terselesaikan.
    preg_match_all('/"\$ref":"#\/components\/(schemas|responses)\/(\w+)"/', (string) json_encode($spek), $m, PREG_SET_ORDER);
    foreach ($m as [, $jenis, $nama]) {
        expect(isset($spek['components'][$jenis][$nama]))->toBeTrue("\$ref {$jenis}/{$nama} tidak ada");
    }
});

it('setiap respons endpoint GET atas data demo cocok dengan skema OpenAPI', function () {
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class);

    $admin = User::query()->where('email', 'admin-unit@nuqth.test')->firstOrFail();
    $super = User::query()->role('super_admin')->firstOrFail();
    $token = $super->createToken('kontrak', Skop::kode(), now()->addDay())->plainTextToken;
    $spek = SpesifikasiOpenApi::bangun();
    $komponen = $spek['components']['schemas'];
    $santriId = Santri::query()->withoutGlobalScopes()->value('id');
    $kosong = [];

    foreach (Katalog::semua() as $e) {
        if ($e->metode !== 'GET') {
            continue;
        }
        $jalur = str_replace('{santri}', (string) $santriId, $e->jalur);
        $r = $this->withToken($token)->getJson('/api/v1/'.$jalur.(SpesifikasiOpenApi::berhalaman($e) ? '?per_page=20' : ''));
        expect($r->status())->toBe(200, "{$e->nama}: ".$r->getContent());

        $skema = $spek['paths']['/'.$e->jalur]['get']['responses']['200']['content']['application/json']['schema'];
        $galat = cocokSkema($r->json(), $skema, $komponen);
        expect($galat)->toBe([], "{$e->nama} menyimpang dari kontrak:\n".implode("\n", array_slice($galat, 0, 10)));

        if ($e->koleksi && $r->json('data') === []) {
            $kosong[] = $e->nama;
        }
    }

    // Data demo mengisi sebagian besar daftar, sehingga kontrak benar-benar teruji pada isi nyata.
    expect(count($kosong))->toBeLessThanOrEqual(6, 'Daftar kosong: '.implode(', ', $kosong));

    // Masalah (Problem Details) juga patuh skema.
    $masalah = $this->withToken($token)->getJson('/api/v1/santri?per_page=0');
    expect(cocokSkema($masalah->json(), $komponen['Masalah'], $komponen))->toBe([]);
    expect($admin->id)->toBeInt();
});

it('/docs/api dan openapi.json hanya untuk admin berizin api.view', function () {
    $this->get('/docs/api')->assertRedirect();
    $this->get('/docs/api/openapi.json')->assertRedirect();

    masukSebagai(pengguna('ustadz'));
    $this->get('/docs/api')->assertForbidden();

    masukSebagai(admin());
    $this->withoutVite()->get('/docs/api')->assertOk()
        ->assertSee('Dokumentasi REST API v1')->assertSee('X-Nuqth-Signature')->assertSee('masalah-kunci_dipakai_ulang', false)
        ->assertSee('/api/v1/santri/{santri}', false);
    $this->get('/docs/api/openapi.json')->assertOk()->assertJsonPath('openapi', '3.1.0');
});
