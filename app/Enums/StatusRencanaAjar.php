<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum StatusRencanaAjar: string implements HasColor, HasIcon, HasLabel
{
    case Draf = 'draf';
    case Diajukan = 'diajukan';
    case Disetujui = 'disetujui';
    case Dikembalikan = 'dikembalikan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draf => 'Draf',
            self::Diajukan => 'Diajukan',
            self::Disetujui => 'Disetujui',
            self::Dikembalikan => 'Perlu perbaikan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draf => 'gray',
            self::Diajukan => 'warning',
            self::Disetujui => 'success',
            self::Dikembalikan => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Draf => Heroicon::OutlinedPencilSquare,
            self::Diajukan => Heroicon::OutlinedClock,
            self::Disetujui => Heroicon::OutlinedCheckBadge,
            self::Dikembalikan => Heroicon::OutlinedArrowUturnLeft,
        };
    }

    /** Hanya draf & yang dikembalikan yang masih bisa diubah penyusunnya. */
    public function bisaDiubah(): bool
    {
        return $this === self::Draf || $this === self::Dikembalikan;
    }
}
