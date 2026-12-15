<?php

namespace App\Integrations\Ai;

final readonly class JawabanAi
{
    public function __construct(
        public string $teks,
        public bool $yakin,
        public string $penyedia,
        public ?int $artikelId = null,
        public float $skor = 0.0,
    ) {}
}
