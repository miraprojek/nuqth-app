<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Status antrean cetak rapor PDF (job). */
enum StatusCetak: string implements HasColor, HasIcon, HasLabel
{
    case Antre = 'antre';
    case Proses = 'proses';
    case Selesai = 'selesai';
    case Gagal = 'gagal';

    public function getLabel(): string
    {
        return match ($this) {
            self::Antre => 'Dalam antrean',
            self::Proses => 'Sedang dibuat',
            self::Selesai => 'Siap diunduh',
            self::Gagal => 'Gagal',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Antre, self::Proses => 'info',
            self::Selesai => 'success',
            self::Gagal => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Antre => Heroicon::OutlinedClock,
            self::Proses => Heroicon::OutlinedArrowPath,
            self::Selesai => Heroicon::OutlinedDocumentArrowDown,
            self::Gagal => Heroicon::OutlinedExclamationTriangle,
        };
    }
}
