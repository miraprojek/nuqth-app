<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Status absen wajah/lokasi: otomatis sah, atau lewat antrean persetujuan (di luar geofence / curiga fake GPS). */
enum StatusPersetujuanAbsen: string implements HasColor, HasIcon, HasLabel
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

    /** Ikon pendamping warna (SPEC §15A.3 butir 3). */
    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Otomatis => Heroicon::OutlinedCheckBadge,
            self::Menunggu => Heroicon::OutlinedClock,
            self::Disetujui => Heroicon::OutlinedCheckCircle,
            self::Ditolak => Heroicon::OutlinedXCircle,
        };
    }
}
