<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Peran penguji lisan (Tahap 12C-2). */
enum PeranPenguji: string implements HasLabel
{
    case Ketua = 'ketua';
    case Anggota = 'anggota';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ketua => 'Ketua majelis',
            self::Anggota => 'Anggota',
        };
    }
}
