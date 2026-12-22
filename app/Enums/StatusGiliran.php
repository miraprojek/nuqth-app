<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Status antrean ujian lisan (Tahap 12C-2). */
enum StatusGiliran: string implements HasLabel
{
    case Menunggu = 'menunggu';
    case Dipanggil = 'dipanggil';
    case Berlangsung = 'berlangsung';
    case Selesai = 'selesai';
    case Dilewati = 'dilewati';

    public function getLabel(): string
    {
        return match ($this) {
            self::Menunggu => 'Menunggu',
            self::Dipanggil => 'Dipanggil',
            self::Berlangsung => 'Sedang diuji',
            self::Selesai => 'Selesai',
            self::Dilewati => 'Dilewati',
        };
    }

    /** Jenis lencana `<x-nq.status>`. */
    public function lencana(): string
    {
        return match ($this) {
            self::Menunggu => 'netral',
            self::Dipanggil => 'warn',
            self::Berlangsung => 'info',
            self::Selesai => 'ok',
            self::Dilewati => 'danger',
        };
    }
}
