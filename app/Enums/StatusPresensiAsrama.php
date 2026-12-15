<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Status presensi asrama malam/subuh. Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum StatusPresensiAsrama: string implements HasColor, HasIcon, HasLabel
{
    case Hadir = 'hadir';
    case Izin = 'izin';
    case Sakit = 'sakit';
    case Pulang = 'pulang';
    case Alpa = 'alpa';

    public function getLabel(): string
    {
        return match ($this) {
            self::Hadir => 'Hadir',
            self::Izin => 'Izin',
            self::Sakit => 'Sakit',
            self::Pulang => 'Pulang (izin)',
            self::Alpa => 'Tidak di kamar',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Hadir => 'success',
            self::Izin => 'warning',
            self::Sakit => 'info',
            self::Pulang => 'gray',
            self::Alpa => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Hadir => Heroicon::OutlinedCheckCircle,
            self::Izin => Heroicon::OutlinedDocumentText,
            self::Sakit => Heroicon::OutlinedHeart,
            self::Pulang => Heroicon::OutlinedHome,
            self::Alpa => Heroicon::OutlinedXCircle,
        };
    }
}
