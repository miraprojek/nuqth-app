<?php

namespace App\Api;

use App\Actions\Action;

/**
 * Satu endpoint REST API v1 dalam `App\Api\Katalog` (D-124). Dari deklarasi ini dibuat rute,
 * dokumen OpenAPI 3.1, dan daftar uji kontrak — dokumentasi tidak bisa tertinggal dari kode.
 */
final readonly class Endpoint
{
    /**
     * @param  array{0: class-string, 1: string}  $aksi  controller & metode
     * @param  array<string, array{0: string, 1: string}>  $parameter  query: nama => [tipe ringkas, keterangan]
     * @param  class-string<Action>|null  $action  Action yang dijalankan (badan permintaan diturunkan dari rules())
     * @param  list<string>  $badanKecuali  kunci rules yang diambil dari jalur, bukan badan
     * @param  array<string, string>|null  $badan  skema badan ringkas (menggantikan turunan rules)
     * @param  list<string>  $skopOpsional  skop yang memperkaya respons bila dimiliki
     */
    public function __construct(
        public string $nama,
        public string $metode,
        public string $jalur,
        public array $aksi,
        public ?string $skop,
        public string $grup,
        public string $ringkasan,
        public ?string $deskripsi = null,
        public ?string $skema = null,
        public bool $koleksi = false,
        public array $parameter = [],
        public ?string $action = null,
        public array $badanKecuali = [],
        public ?array $badan = null,
        public bool $idempoten = false,
        public bool $dryRun = false,
        public int $status = 200,
        public array $skopOpsional = [],
    ) {}

    public function operationId(): string
    {
        return str_replace(['.', '-'], '_', $this->nama);
    }

    /** @return list<string> nama parameter jalur, mis. `santri` dari `santri/{santri}` */
    public function parameterJalur(): array
    {
        preg_match_all('/\{(\w+)\}/', $this->jalur, $m);

        return $m[1];
    }
}
