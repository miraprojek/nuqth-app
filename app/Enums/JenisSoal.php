<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Jenis butir di bank soal (SPEC §6.3). */
enum JenisSoal: string implements HasLabel
{
    case Pg = 'pg';
    case PgKompleks = 'pg_kompleks';
    case Isian = 'isian';
    case Esai = 'esai';
    case Menjodohkan = 'menjodohkan';
    case Bs = 'bs'; // hanya bank CBT (Tahap 12C-1)

    public function getLabel(): string
    {
        return match ($this) {
            self::Pg => 'Pilihan ganda',
            self::PgKompleks => 'Pilihan ganda kompleks',
            self::Isian => 'Isian singkat',
            self::Esai => 'Esai',
            self::Menjodohkan => 'Menjodohkan',
            self::Bs => 'Benar–salah',
        };
    }

    public function singkatan(): string
    {
        return match ($this) {
            self::Pg => 'PG',
            self::PgKompleks => 'PGK',
            self::Isian => 'ISI',
            self::Esai => 'ESAI',
            self::Menjodohkan => 'JODOH',
            self::Bs => 'BS',
        };
    }

    /**
     * Jenis di bank soal lama (sebelum 12C-1).
     *
     * @return array<string, string>
     */
    public static function opsiLama(): array
    {
        return array_column(array_map(fn (self $j): array => [$j->value, $j->getLabel()], array_filter(self::cases(), fn (self $j): bool => $j !== self::Bs)), 1, 0);
    }

    /** Memakai daftar opsi (soal_opsi). */
    public function pakaiOpsi(): bool
    {
        return in_array($this, [self::Pg, self::PgKompleks, self::Menjodohkan], true);
    }

    /** Dinilai otomatis saat peserta selesai; esai dikoreksi ustadz. */
    public function otomatis(): bool
    {
        return $this !== self::Esai;
    }
}
