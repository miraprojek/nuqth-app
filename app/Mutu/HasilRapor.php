<?php

namespace App\Mutu;

use App\Enums\KategoriMutu;
use Carbon\CarbonImmutable;

/** Hasil lengkap Rapor Pondok: 8 indikator + skor total (null bila bidang yang cukup datanya < 3). */
final readonly class HasilRapor
{
    /** @param  list<HasilIndikator>  $indikator */
    public function __construct(
        public array $indikator,
        public ?int $skor,
        public int $bidangCukup,
        public CarbonImmutable $dihitungPada,
        public string $cakupan,
    ) {}

    public function kategori(): ?KategoriMutu
    {
        return $this->skor === null ? null : KategoriMutu::dariSkor($this->skor);
    }

    public function indikator(string $key): ?HasilIndikator
    {
        foreach ($this->indikator as $i) {
            if ($i->key === $key) {
                return $i;
            }
        }

        return null;
    }

    /** @return list<HasilIndikator> */
    public function kurangData(): array
    {
        return array_values(array_filter($this->indikator, fn (HasilIndikator $i): bool => ! $i->cukup));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'indikator' => array_map(fn (HasilIndikator $i): array => $i->toArray(), $this->indikator),
            'skor' => $this->skor,
            'bidang_cukup' => $this->bidangCukup,
            'dihitung_pada' => $this->dihitungPada->toIso8601String(),
            'cakupan' => $this->cakupan,
        ];
    }

    /** @param  array<string, mixed>  $a */
    public static function fromArray(array $a): self
    {
        $indikator = array_values(array_map(fn (array $i): HasilIndikator => HasilIndikator::fromArray($i), (array) ($a['indikator'] ?? [])));

        return new self($indikator, isset($a['skor']) ? (int) $a['skor'] : null, (int) ($a['bidang_cukup'] ?? 0),
            CarbonImmutable::parse((string) ($a['dihitung_pada'] ?? 'now')), (string) ($a['cakupan'] ?? 'semua'));
    }
}
