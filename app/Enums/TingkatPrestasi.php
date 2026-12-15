<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Tingkat lomba/prestasi. Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum TingkatPrestasi: string implements HasColor, HasIcon, HasLabel
{
    case Pondok = 'pondok';
    case Kecamatan = 'kecamatan';
    case Kabupaten = 'kabupaten';
    case Provinsi = 'provinsi';
    case Nasional = 'nasional';
    case Internasional = 'internasional';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pondok => 'Pondok',
            self::Kecamatan => 'Kecamatan',
            self::Kabupaten => 'Kabupaten/Kota',
            self::Provinsi => 'Provinsi',
            self::Nasional => 'Nasional',
            self::Internasional => 'Internasional',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pondok => 'gray',
            self::Kecamatan => 'info',
            self::Kabupaten => 'info',
            self::Provinsi => 'primary',
            self::Nasional => 'gold',
            self::Internasional => 'gold',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Pondok => Heroicon::OutlinedHome,
            self::Kecamatan => Heroicon::OutlinedMapPin,
            self::Kabupaten => Heroicon::OutlinedMap,
            self::Provinsi => Heroicon::OutlinedMap,
            self::Nasional => Heroicon::OutlinedFlag,
            self::Internasional => Heroicon::OutlinedGlobeAsiaAustralia,
        };
    }
}
