<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Status baris antrean notifikasi. Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum StatusOutbox: string implements HasColor, HasIcon, HasLabel
{
    case Menunggu = 'menunggu';
    case Terkirim = 'terkirim';
    case Gagal = 'gagal';
    case Dilewati = 'dilewati';

    public function getLabel(): string
    {
        return match ($this) {
            self::Menunggu => 'Menunggu',
            self::Terkirim => 'Terkirim',
            self::Gagal => 'Gagal',
            self::Dilewati => 'Dilewati',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Menunggu => 'warning',
            self::Terkirim => 'success',
            self::Gagal => 'danger',
            self::Dilewati => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Menunggu => Heroicon::OutlinedClock,
            self::Terkirim => Heroicon::OutlinedCheckCircle,
            self::Gagal => Heroicon::OutlinedXCircle,
            self::Dilewati => Heroicon::OutlinedForward,
        };
    }
}
