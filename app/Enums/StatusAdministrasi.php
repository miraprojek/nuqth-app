<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Status butir checklist administrasi ustadz (SPEC §6.8). Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum StatusAdministrasi: string implements HasColor, HasIcon, HasLabel
{
    case Diunggah = 'diunggah';
    case Diverifikasi = 'diverifikasi';
    case Ditolak = 'ditolak';

    public function getLabel(): string
    {
        return match ($this) {
            self::Diunggah => 'Menunggu verifikasi',
            self::Diverifikasi => 'Terverifikasi',
            self::Ditolak => 'Perlu diperbaiki',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Diunggah => 'warning',
            self::Diverifikasi => 'success',
            self::Ditolak => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Diunggah => Heroicon::OutlinedClock,
            self::Diverifikasi => Heroicon::OutlinedCheckBadge,
            self::Ditolak => Heroicon::OutlinedXCircle,
        };
    }
}
