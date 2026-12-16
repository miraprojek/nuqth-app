<?php

namespace App\Mutu;

use App\Enums\KategoriMutu;

/**
 * Hasil satu indikator Rapor Pondok. Skor hanya bermakna bila `cukup` (syarat data minimum terpenuhi);
 * bila tidak, `kekurangan` menjelaskan data apa yang perlu dilengkapi (dipakai halaman Kesiapan Data).
 */
final readonly class HasilIndikator
{
    /** @param  array<string, int|float>  $data */
    public function __construct(
        public string $key,
        public string $label,
        public ?int $skor,
        public bool $cukup,
        public string $keterangan,
        public string $kekurangan = '',
        public array $data = [],
    ) {}

    public function kategori(): ?KategoriMutu
    {
        return $this->cukup && $this->skor !== null ? KategoriMutu::dariSkor($this->skor) : null;
    }

    /** @return array{key: string, label: string, skor: int|null, cukup: bool, keterangan: string, kekurangan: string, data: array<string, int|float>} */
    public function toArray(): array
    {
        return ['key' => $this->key, 'label' => $this->label, 'skor' => $this->skor, 'cukup' => $this->cukup,
            'keterangan' => $this->keterangan, 'kekurangan' => $this->kekurangan, 'data' => $this->data];
    }

    /** @param  array<string, mixed>  $a */
    public static function fromArray(array $a): self
    {
        $data = is_array($a['data'] ?? null) ? $a['data'] : [];

        return new self((string) $a['key'], (string) $a['label'], isset($a['skor']) ? (int) $a['skor'] : null, (bool) $a['cukup'],
            (string) ($a['keterangan'] ?? ''), (string) ($a['kekurangan'] ?? ''), $data);
    }
}
