<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Cara menskor PGK, benar-salah, dan menjodohkan (docs/referensi/cbt-an-naba.md §8). */
enum ModeSkor: string implements HasLabel
{
    case Parsial = 'parsial';
    case Mutlak = 'mutlak';

    public function getLabel(): string
    {
        return match ($this) {
            self::Parsial => 'Parsial (sebagian benar dapat nilai)',
            self::Mutlak => 'Mutlak (harus benar semua)',
        };
    }
}
