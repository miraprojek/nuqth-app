<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Prioritas notifikasi: hanya "tinggi" yang boleh menembus jam tenang (SPEC §10.2). Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum PrioritasNotifikasi: string implements HasColor, HasIcon, HasLabel
{
    case Normal = 'normal';
    case Tinggi = 'tinggi';

    public function getLabel(): string
    {
        return match ($this) {
            self::Normal => 'Normal',
            self::Tinggi => 'Tinggi (tembus jam tenang)',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Normal => 'gray',
            self::Tinggi => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Normal => Heroicon::OutlinedMinusCircle,
            self::Tinggi => Heroicon::OutlinedExclamationTriangle,
        };
    }
}
