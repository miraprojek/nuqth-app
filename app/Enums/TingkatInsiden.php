<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Tingkat insiden ujian (Tahap 12C-2). */
enum TingkatInsiden: string implements HasLabel
{
    case Ringan = 'ringan';
    case Sedang = 'sedang';
    case Berat = 'berat';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ringan => 'Ringan',
            self::Sedang => 'Sedang',
            self::Berat => 'Berat',
        };
    }

    /** Jenis lencana `<x-nq.status>`. */
    public function lencana(): string
    {
        return match ($this) {
            self::Ringan => 'info',
            self::Sedang => 'warn',
            self::Berat => 'danger',
        };
    }
}
