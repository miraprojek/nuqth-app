<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Ketercapaian butir silabus pada satu pertemuan (Tahap 12B, D-142). */
enum Ketercapaian: string implements HasColor, HasLabel
{
    case Tuntas = 'tuntas';
    case Sebagian = 'sebagian';
    case Belum = 'belum';

    public function getLabel(): string
    {
        return match ($this) {
            self::Tuntas => 'Tuntas',
            self::Sebagian => 'Sebagian',
            self::Belum => 'Belum tercapai',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Tuntas => 'success',
            self::Sebagian => 'warning',
            self::Belum => 'danger',
        };
    }

    /** Jenis untuk <x-nq.status> (ikon + teks). */
    public function status(): string
    {
        return match ($this) {
            self::Tuntas => 'ok',
            self::Sebagian => 'warn',
            self::Belum => 'danger',
        };
    }
}
