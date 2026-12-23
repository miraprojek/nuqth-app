<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Laporan `terbit` isinya beku; mengubahnya berarti menariknya ke `draf` dulu (D-203). */
enum StatusLaporanKepribadian: string implements HasLabel
{
    case Draf = 'draf';
    case Terbit = 'terbit';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draf => 'Draf',
            self::Terbit => 'Terbit',
        };
    }
}
