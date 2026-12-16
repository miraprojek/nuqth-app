<?php

namespace App\Api\Dokumentasi;

use App\Actions\Action;
use App\Api\Endpoint;
use App\Api\Katalog;
use App\Api\Masalah;
use App\Api\Skema;
use App\Api\Skop;
use Throwable;

/**
 * Dokumen OpenAPI 3.1 REST API v1 (SPEC §12, D-124), dibangun dari Katalog + Skema + rules() Action.
 * Disajikan di `/docs/api/openapi.json` (hanya admin) dan dipakai tes kontrak.
 */
final class SpesifikasiOpenApi
{
    /** @return array<string, mixed> */
    public static function bangun(): array
    {
        $paths = [];
        $tags = [];

        foreach (Katalog::semua() as $e) {
            $paths['/'.$e->jalur][strtolower($e->metode)] = self::operasi($e);
            $tags[$e->grup] = true;
        }
        ksort($paths);

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => config('app.name').' REST API',
                'version' => Katalog::VERSI,
                'description' => 'REST API v1 untuk integrasi (n8n, aplikasi lain). Autentikasi token Bearer; izin token = izin pemilik ∩ skop. Kesalahan memakai RFC 9457 Problem Details.',
            ],
            'servers' => [['url' => url('/api/v1')]],
            'security' => [['bearer' => []]],
            'tags' => array_map(fn (string $t): array => ['name' => $t], array_keys($tags)),
            'paths' => $paths,
            'components' => [
                'securitySchemes' => ['bearer' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'Token API dari menu Sistem › Token API.']],
                'schemas' => Skema::komponen() + ['Masalah' => self::skemaMasalah(), 'Halaman' => self::skemaHalaman()],
                'responses' => self::responsMasalah(),
            ],
            'x-skop' => array_map(fn (array $s): array => ['label' => $s['label'], 'grup' => $s['grup'], 'sensitif' => $s['sensitif']], Skop::semua()),
            'x-webhook' => ['event' => array_keys((array) config('nuqth_webhook.event', []))],
        ];
    }

    /** @return array<string, mixed> */
    private static function operasi(Endpoint $e): array
    {
        $op = [
            'operationId' => $e->operationId(),
            'tags' => [$e->grup],
            'summary' => $e->ringkasan,
            'description' => trim(($e->deskripsi ?? '')."\n\nSkop: ".($e->skop === null ? '(tanpa skop)' : '`'.$e->skop.'`')
                .($e->skopOpsional === [] ? '' : '; opsional: `'.implode('`, `', $e->skopOpsional).'`')),
            'x-skop' => $e->skop,
            'parameters' => self::parameter($e),
            'responses' => self::respons($e),
        ];

        if ($e->metode !== 'GET') {
            $op['requestBody'] = ['required' => true, 'content' => ['application/json' => ['schema' => self::badan($e)]]];
        }
        if ($op['parameters'] === []) {
            unset($op['parameters']);
        }

        return $op;
    }

    /** @return list<array<string, mixed>> */
    private static function parameter(Endpoint $e): array
    {
        $hasil = [];
        foreach ($e->parameterJalur() as $p) {
            $hasil[] = ['name' => $p, 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer', 'minimum' => 1]];
        }
        foreach ($e->parameter as $nama => [$tipe, $ket]) {
            $hasil[] = ['name' => $nama, 'in' => 'query', 'required' => false, 'description' => $ket, 'schema' => Skema::tipe($tipe)];
        }
        if ($e->dryRun) {
            $hasil[] = ['name' => 'dry_run', 'in' => 'query', 'required' => false, 'description' => 'Isi `1` untuk simulasi: validasi & pratinjau tanpa menyimpan.', 'schema' => ['type' => 'integer', 'enum' => [0, 1]]];
        }
        if (in_array($e->metode, ['POST', 'PATCH'], true)) {
            $hasil[] = ['name' => 'Idempotency-Key', 'in' => 'header', 'required' => $e->idempoten,
                'description' => ($e->idempoten ? 'Wajib. ' : 'Opsional. ').'String unik (mis. UUID) per transaksi; permintaan identik dengan kunci sama diputar ulang 24 jam.',
                'schema' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255]];
        }

        return $hasil;
    }

    /** @return array<string, mixed> */
    public static function badan(Endpoint $e): array
    {
        if ($e->badan !== null) {
            $s = Skema::objek($e->badan);
            $s['required'] = array_values(array_filter(array_keys($e->badan), fn (string $k): bool => ! str_starts_with($e->badan[$k], '?')));

            return $s;
        }

        if ($e->action === null) {
            return ['type' => 'object'];
        }

        try {
            /** @var Action $action */
            $action = app($e->action);

            return AturanKeSkema::badan($action->rules([]), $e->badanKecuali);
        } catch (Throwable) {
            return ['type' => 'object', 'description' => 'Lihat pesan validasi 422 untuk kolom yang dibutuhkan.'];
        }
    }

    /** @return array<string, mixed> skema `data` respons sukses */
    public static function skemaData(Endpoint $e): array
    {
        $satu = $e->skema === null ? ['type' => 'object'] : ['$ref' => '#/components/schemas/'.$e->skema];

        return $e->koleksi ? ['type' => 'array', 'items' => $satu] : $satu;
    }

    public static function berhalaman(Endpoint $e): bool
    {
        return $e->koleksi && isset($e->parameter['cursor']);
    }

    /** @return array<int|string, mixed> kunci = kode HTTP */
    private static function respons(Endpoint $e): array
    {
        $badan = ['type' => 'object', 'required' => ['data'], 'properties' => ['data' => self::skemaData($e)]];

        if (self::berhalaman($e)) {
            $badan['required'] = ['data', 'meta', 'links'];
            $badan['properties'] += ['meta' => self::skemaHalaman()['properties']['meta'], 'links' => self::skemaHalaman()['properties']['links']];
        }
        if ($e->metode !== 'GET') {
            $badan['properties'] += ['pesan' => ['type' => ['string', 'null']], 'dry_run' => ['type' => 'boolean'], 'peringatan' => ['type' => 'array', 'items' => ['type' => 'string']]];
        }

        $hasil = [(string) ($e->metode === 'GET' ? 200 : $e->status) => ['description' => 'Berhasil', 'content' => ['application/json' => ['schema' => $badan]]]];

        if ($e->dryRun && $e->status !== 200) {
            $hasil['200'] = ['description' => 'Hasil *dry run* (tidak disimpan)', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'required' => ['dry_run'], 'properties' => ['data' => [], 'pesan' => ['type' => ['string', 'null']], 'dry_run' => ['const' => true]]]]]];
        }
        if ($e->action !== null) {
            $hasil['202'] = ['description' => 'Menunggu persetujuan manusia', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['persetujuan' => ['type' => 'object'], 'pesan' => ['type' => 'string']]]]]];
        }

        foreach (['401', '403', '404', '422', '429'] as $kode) {
            $hasil[$kode] = ['$ref' => '#/components/responses/Masalah'.$kode];
        }
        if ($e->idempoten) {
            $hasil['409'] = ['$ref' => '#/components/responses/Masalah409'];
            $hasil['428'] = ['$ref' => '#/components/responses/Masalah428'];
        }

        return $hasil;
    }

    /** @return array<string, mixed> */
    private static function responsMasalah(): array
    {
        $hasil = [];
        foreach (['401', '403', '404', '409', '422', '428', '429'] as $kode) {
            $daftar = array_keys(array_filter(Masalah::DAFTAR, fn (array $m): bool => (string) $m[0] === $kode));
            $hasil['Masalah'.$kode] = [
                'description' => 'Problem Details: '.implode(', ', $daftar),
                'content' => ['application/problem+json' => ['schema' => ['$ref' => '#/components/schemas/Masalah']]],
            ];
        }

        return $hasil;
    }

    /** @return array<string, mixed> */
    private static function skemaMasalah(): array
    {
        return [
            'type' => 'object',
            'required' => ['type', 'title', 'status', 'kode'],
            'properties' => [
                'type' => ['type' => 'string', 'format' => 'uri'], 'title' => ['type' => 'string'], 'status' => ['type' => 'integer'],
                'detail' => ['type' => ['string', 'null']], 'instance' => ['type' => 'string'],
                'kode' => ['type' => 'string', 'enum' => array_keys(Masalah::DAFTAR)],
                'errors' => ['type' => 'object', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]],
                'skop_dibutuhkan' => ['type' => 'array', 'items' => ['type' => 'string']],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function skemaHalaman(): array
    {
        return ['type' => 'object', 'properties' => [
            'meta' => ['type' => 'object', 'required' => ['per_page', 'next_cursor', 'prev_cursor'], 'properties' => [
                'per_page' => ['type' => 'integer'], 'next_cursor' => ['type' => ['string', 'null']], 'prev_cursor' => ['type' => ['string', 'null']],
            ]],
            'links' => ['type' => 'object', 'required' => ['next', 'prev'], 'properties' => [
                'next' => ['type' => ['string', 'null']], 'prev' => ['type' => ['string', 'null']],
            ]],
        ]];
    }
}
