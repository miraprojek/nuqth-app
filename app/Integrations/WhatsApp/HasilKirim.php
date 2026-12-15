<?php

namespace App\Integrations\WhatsApp;

/** Hasil satu pengiriman. `bisaUlang` = galat sementara (jaringan/limit) yang layak dicoba ulang. */
final readonly class HasilKirim
{
    public function __construct(
        public bool $berhasil,
        public ?string $ref = null,
        public ?string $error = null,
        public bool $bisaUlang = true,
    ) {}

    public static function sukses(?string $ref = null): self
    {
        return new self(true, $ref);
    }

    public static function gagal(string $error, bool $bisaUlang = true): self
    {
        return new self(false, null, mb_substr($error, 0, 480), $bisaUlang);
    }
}
