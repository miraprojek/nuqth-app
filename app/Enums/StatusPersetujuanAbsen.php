<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Status absen wajah/lokasi: otomatis sah, atau lewat antrean persetujuan (di luar geofence / curiga fake GPS). */
enum StatusPersetujuanAbsen: string implements HasColor, HasLabel
{
    case Otomatis = 'otomatis';
    case Menunggu = 'menunggu';
    case Disetujui = 'disetujui';
    case Ditolak = 'ditolak';

    public function getLabel(): string
    {
        return match ($this) {
            self::Otomatis => 'Sah otomatis',
            self::Menunggu => 'Menunggu persetujuan',
            self::Disetujui => 'Disetujui',
            self::Ditolak => 'Ditolak',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Otomatis => 'gray',
            self::Menunggu => 'warning',
            self::Disetujui => 'success',
            self::Ditolak => 'danger',
        };
    }
}
