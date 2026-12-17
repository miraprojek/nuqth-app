<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Status pemeriksaan satu berkas pendaftar SPMB. */
enum StatusDokumenSpmb: string implements HasColor, HasIcon, HasLabel
{
    case Menunggu = 'menunggu';
    case Sah = 'sah';
    case Perbaiki = 'perbaiki';

    public function getLabel(): string
    {
        return match ($this) {
            self::Menunggu => 'Menunggu diperiksa',
            self::Sah => 'Sah',
            self::Perbaiki => 'Perlu diganti',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Menunggu => 'gray',
            self::Sah => 'success',
            self::Perbaiki => 'warning',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Menunggu => Heroicon::OutlinedClock,
            self::Sah => Heroicon::OutlinedCheckCircle,
            self::Perbaiki => Heroicon::OutlinedExclamationTriangle,
        };
    }

    public function lencana(): string
    {
        return match ($this) {
            self::Menunggu => 'netral',
            self::Sah => 'ok',
            self::Perbaiki => 'warn',
        };
    }
}
