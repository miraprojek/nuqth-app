<?php

namespace App\Integrations\Ai;

/**
 * Jawaban AiGateway. `status`: ok | luring (tidak ada penyedia/semua gagal → pemanggil memakai cadangan lokal)
 * | kuota | batas_laju | nonaktif.
 */
final readonly class JawabanAi
{
    public function __construct(
        public string $teks,
        public bool $yakin,
        public string $penyedia,
        public ?int $artikelId = null,
        public float $skor = 0.0,
        public string $status = 'ok',
        public int $tokenMasuk = 0,
        public int $tokenKeluar = 0,
    ) {}

    public static function tertahan(string $status, string $pesan): self
    {
        return new self($pesan, false, 'lokal', status: $status);
    }

    public function ok(): bool
    {
        return $this->status === 'ok';
    }
}
