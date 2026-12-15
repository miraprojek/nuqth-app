<?php

namespace App\Checkers\Keuangan;

use App\Enums\Lampu;

/**
 * Hasil satu pemeriksaan Papan Kendali.
 */
final readonly class HasilPemeriksaan
{
    public function __construct(
        public string $kunci,
        public string $judul,
        public string $kategori,
        public Lampu $lampu,
        public string $pesan,
        public ?string $tautan = null,
    ) {}

    /** @return array{kunci: string, judul: string, kategori: string, lampu: string, pesan: string, tautan: string|null} */
    public function toArray(): array
    {
        return ['kunci' => $this->kunci, 'judul' => $this->judul, 'kategori' => $this->kategori, 'lampu' => $this->lampu->value, 'pesan' => $this->pesan, 'tautan' => $this->tautan];
    }

    /** @param  array{kunci: string, judul: string, kategori: string, lampu: string, pesan: string, tautan: string|null}  $a */
    public static function fromArray(array $a): self
    {
        return new self($a['kunci'], $a['judul'], $a['kategori'], Lampu::from($a['lampu']), $a['pesan'], $a['tautan']);
    }
}
