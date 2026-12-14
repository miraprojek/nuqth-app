<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Status laporan keamanan kelas (SPEC §6.4): diteruskan ke BK lalu selesai. */
enum StatusLaporanKeamanan: string implements HasColor, HasLabel
{
    case Menunggu = 'menunggu';
    case DiteruskanBk = 'diteruskan_bk';
    case Selesai = 'selesai';

    public function getLabel(): string
    {
        return match ($this) {
            self::Menunggu => 'Menunggu',
            self::DiteruskanBk => 'Diteruskan ke BK',
            self::Selesai => 'Selesai',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Menunggu => 'danger',
            self::DiteruskanBk => 'warning',
            self::Selesai => 'success',
        };
    }
}
