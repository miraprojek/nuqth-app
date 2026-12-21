<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Moda utama event ujian (Tahap 12C-1). */
enum ModaUjian: string implements HasLabel
{
    case Tulis = 'tulis';
    case Lisan = 'lisan';
    case Cbt = 'cbt';
    case Campuran = 'campuran';

    public function getLabel(): string
    {
        return match ($this) {
            self::Tulis => 'Tulis (Tahriri)',
            self::Lisan => 'Lisan (Syafahi)',
            self::Cbt => 'CBT',
            self::Campuran => 'Campuran',
        };
    }

    public function menerimaCbt(): bool
    {
        return in_array($this, [self::Cbt, self::Campuran], true);
    }
}
