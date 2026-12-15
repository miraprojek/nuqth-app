<?php

namespace App\Accounting;

use App\Enums\Dana;

/**
 * Satu baris draf jurnal: satu sisi saja (debit ATAU kredit), rupiah bulat > 0.
 */
final readonly class BarisJurnal
{
    public function __construct(
        public int $akunId,
        public int $debit = 0,
        public int $kredit = 0,
        public Dana $dana = Dana::TanpaPembatasan,
        public ?string $keterangan = null,
        public ?int $santriId = null,
    ) {}

    public static function debit(int $akunId, int $jumlah, Dana $dana = Dana::TanpaPembatasan, ?string $keterangan = null, ?int $santriId = null): self
    {
        return new self($akunId, debit: $jumlah, dana: $dana, keterangan: $keterangan, santriId: $santriId);
    }

    public static function kredit(int $akunId, int $jumlah, Dana $dana = Dana::TanpaPembatasan, ?string $keterangan = null, ?int $santriId = null): self
    {
        return new self($akunId, kredit: $jumlah, dana: $dana, keterangan: $keterangan, santriId: $santriId);
    }

    /** Baris dengan sisi terbalik (untuk jurnal pembalik). */
    public function dibalik(): self
    {
        return new self($this->akunId, debit: $this->kredit, kredit: $this->debit, dana: $this->dana, keterangan: $this->keterangan, santriId: $this->santriId);
    }

    /** Debit − kredit (positif = sisi debit). */
    public function bersih(): int
    {
        return $this->debit - $this->kredit;
    }
}
