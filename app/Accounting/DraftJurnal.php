<?php

namespace App\Accounting;

use App\Enums\Dana;
use App\Enums\SumberJurnal;

/**
 * Draf jurnal hasil PostingRule, sebelum disimpan oleh JurnalPoster. Murni (tanpa DB) sehingga
 * keseimbangannya dapat diuji unit (SPEC §9 butir 9).
 */
final readonly class DraftJurnal
{
    /**
     * @param  list<BarisJurnal>  $baris
     */
    public function __construct(
        public string $tanggal,
        public string $keterangan,
        public SumberJurnal $sumber,
        public array $baris,
        public ?int $unitId = null,
        public ?string $sumberType = null,
        public ?int $sumberId = null,
        public ?int $voidOfId = null,
    ) {}

    public function totalDebit(): int
    {
        return array_sum(array_map(fn (BarisJurnal $b): int => $b->debit, $this->baris));
    }

    public function totalKredit(): int
    {
        return array_sum(array_map(fn (BarisJurnal $b): int => $b->kredit, $this->baris));
    }

    /**
     * Selisih debit − kredit per dana (harus 0 semua).
     *
     * @return array<string, int>
     */
    public function selisihPerDana(): array
    {
        $selisih = [];

        foreach ($this->baris as $b) {
            $selisih[$b->dana->value] = ($selisih[$b->dana->value] ?? 0) + $b->bersih();
        }

        return $selisih;
    }

    public function seimbang(): bool
    {
        return $this->galat() === [];
    }

    /**
     * Pelanggaran aturan keras jurnal (kosong = sah).
     *
     * @return list<string>
     */
    public function galat(): array
    {
        $galat = [];

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->tanggal) !== 1) {
            $galat[] = 'Tanggal jurnal tidak valid.';
        }

        if (count($this->baris) < 2) {
            $galat[] = 'Jurnal minimal dua baris.';
        }

        foreach ($this->baris as $i => $b) {
            $satuSisi = ($b->debit > 0 && $b->kredit === 0) || ($b->kredit > 0 && $b->debit === 0);

            if (! $satuSisi) {
                $galat[] = 'Baris '.($i + 1).' harus berisi debit ATAU kredit bernilai positif.';
            }
        }

        if ($this->totalDebit() !== $this->totalKredit()) {
            $galat[] = sprintf('Jurnal tidak seimbang: debit %s ≠ kredit %s.', Rupiah::format($this->totalDebit()), Rupiah::format($this->totalKredit()));
        }

        foreach ($this->selisihPerDana() as $dana => $selisih) {
            if ($selisih !== 0 && $this->totalDebit() === $this->totalKredit()) {
                $galat[] = 'Debit dan kredit dana "'.(Dana::tryFrom($dana)?->getLabel() ?? $dana).'" tidak seimbang.';
            }
        }

        return $galat;
    }

    /** Draf dengan semua baris dibalik (jurnal pembatalan). */
    public function dibalik(string $tanggal, string $keterangan, int $voidOfId): self
    {
        return new self(
            tanggal: $tanggal,
            keterangan: $keterangan,
            sumber: SumberJurnal::Pembatalan,
            baris: array_map(fn (BarisJurnal $b): BarisJurnal => $b->dibalik(), $this->baris),
            unitId: $this->unitId,
            sumberType: $this->sumberType,
            sumberId: $this->sumberId,
            voidOfId: $voidOfId,
        );
    }
}
