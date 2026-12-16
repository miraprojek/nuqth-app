<?php

namespace App\Checkers;

use App\Enums\Lampu;

/** Satu baris "Yang Perlu Anda Kerjakan": jumlah 0 selalu Hijau (beres). */
final readonly class HasilKerja
{
    public function __construct(
        public string $key,
        public string $title,
        public int $jumlah,
        public Lampu $lampu,
        public ?string $url,
    ) {}

    public static function dari(WorkChecker $checker, int $jumlah): self
    {
        return new self($checker->key(), $checker->title(), $jumlah, $jumlah > 0 ? $checker->severity() : Lampu::Hijau, $checker->url());
    }

    public function adaPekerjaan(): bool
    {
        return $this->jumlah > 0;
    }

    /** Aksen emas untuk antrean AI agent (SPEC §15A: emas hanya untuk aksen/AI). */
    public function aksenAi(): bool
    {
        return $this->key === 'agent_menunggu';
    }
}
