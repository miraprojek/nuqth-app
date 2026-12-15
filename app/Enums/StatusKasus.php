<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Status kasus BK & rujukan. Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum StatusKasus: string implements HasColor, HasIcon, HasLabel
{
    case Terbuka = 'terbuka';
    case Ditangani = 'ditangani';
    case Dirujuk = 'dirujuk';
    case Selesai = 'selesai';

    public function getLabel(): string
    {
        return match ($this) {
            self::Terbuka => 'Terbuka',
            self::Ditangani => 'Sedang ditangani',
            self::Dirujuk => 'Dirujuk',
            self::Selesai => 'Selesai',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Terbuka => 'danger',
            self::Ditangani => 'warning',
            self::Dirujuk => 'info',
            self::Selesai => 'success',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Terbuka => Heroicon::OutlinedExclamationCircle,
            self::Ditangani => Heroicon::OutlinedClock,
            self::Dirujuk => Heroicon::OutlinedArrowTopRightOnSquare,
            self::Selesai => Heroicon::OutlinedCheckCircle,
        };
    }

    public function terbuka(): bool
    {
        return $this !== self::Selesai;
    }
}
