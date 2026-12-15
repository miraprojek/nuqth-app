<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum StatusBuktiTransfer: string implements HasColor, HasIcon, HasLabel
{
    case Menunggu = 'menunggu';
    case Diverifikasi = 'diverifikasi';
    case Ditolak = 'ditolak';

    public function getLabel(): string
    {
        return match ($this) {
            self::Menunggu => 'Menunggu verifikasi',
            self::Diverifikasi => 'Diverifikasi',
            self::Ditolak => 'Ditolak',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Menunggu => 'warning',
            self::Diverifikasi => 'success',
            self::Ditolak => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Menunggu => Heroicon::OutlinedClock,
            self::Diverifikasi => Heroicon::OutlinedCheckBadge,
            self::Ditolak => Heroicon::OutlinedXCircle,
        };
    }
}
