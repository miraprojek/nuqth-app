<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Jenis ujian/kuis (SPEC §6.5). */
enum JenisUjian: string implements HasLabel
{
    case Uh = 'uh';
    case Pts = 'pts';
    case Pas = 'pas';
    case Kuis = 'kuis';
    case Lisan = 'lisan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Uh => 'Ulangan harian',
            self::Pts => 'Penilaian tengah semester (PTS)',
            self::Pas => 'Penilaian akhir semester (PAS)',
            self::Kuis => 'Kuis',
            self::Lisan => 'Ujian lisan',
        };
    }

    /** Kode komponen nilai yang biasanya menerima hasil ujian ini. */
    public function komponenBawaan(): string
    {
        return match ($this) {
            self::Uh, self::Kuis => 'harian',
            self::Pts => 'pts',
            self::Pas => 'pas',
            // Syafahi di pondok = ujian akhir semester (dibaca kolom ASAS KHS); `praktik` tidak berlaku untuk mapel diniyah (D-167).
            self::Lisan => 'pas',
        };
    }
}
