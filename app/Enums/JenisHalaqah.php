<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Jenis kelompok halaqah. Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum JenisHalaqah: string implements HasColor, HasIcon, HasLabel
{
    case Tahfidz = 'tahfidz';
    case Btq = 'btq';

    public function getLabel(): string
    {
        return match ($this) {
            self::Tahfidz => 'Tahfidz',
            self::Btq => 'BTQ (baca tulis Al-Qur\'an)',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Tahfidz => 'primary',
            self::Btq => 'info',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Tahfidz => Heroicon::OutlinedBookOpen,
            self::Btq => Heroicon::OutlinedPencilSquare,
        };
    }
}
