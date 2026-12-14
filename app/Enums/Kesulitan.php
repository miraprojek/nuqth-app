<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Tingkat kesulitan rencana pembuat soal (SPEC §6.3). Hasil uji empiris ada di analisis butir. */
enum Kesulitan: string implements HasColor, HasLabel
{
    case Mudah = 'mudah';
    case Sedang = 'sedang';
    case Sulit = 'sulit';

    public function getLabel(): string
    {
        return match ($this) {
            self::Mudah => 'Mudah',
            self::Sedang => 'Sedang',
            self::Sulit => 'Sulit',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Mudah => 'success',
            self::Sedang => 'info',
            self::Sulit => 'warning',
        };
    }
}
