<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Status peserta CBT (SPEC §6.5). */
enum StatusPeserta: string implements HasColor, HasIcon, HasLabel
{
    case Belum = 'belum';
    case Mengerjakan = 'mengerjakan';
    case Dijeda = 'dijeda';
    case Selesai = 'selesai';

    public function getLabel(): string
    {
        return match ($this) {
            self::Belum => 'Belum masuk',
            self::Mengerjakan => 'Mengerjakan',
            self::Dijeda => 'Dijeda pengawas',
            self::Selesai => 'Selesai',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Belum => 'gray',
            self::Mengerjakan => 'info',
            self::Dijeda => 'warning',
            self::Selesai => 'success',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Belum => Heroicon::OutlinedClock,
            self::Mengerjakan => Heroicon::OutlinedPencil,
            self::Dijeda => Heroicon::OutlinedPauseCircle,
            self::Selesai => Heroicon::OutlinedCheckCircle,
        };
    }
}
