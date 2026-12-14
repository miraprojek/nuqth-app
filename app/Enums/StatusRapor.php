<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Status rapor (SPEC §7.3): draft → final (wali kelas) → terbit (kurikulum). */
enum StatusRapor: string implements HasColor, HasIcon, HasLabel
{
    case Draft = 'draft';
    case Final = 'final';
    case Terbit = 'terbit';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Final => 'Final',
            self::Terbit => 'Terbit',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'info',
            self::Final => 'warning',
            self::Terbit => 'success',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Draft => Heroicon::OutlinedPencilSquare,
            self::Final => Heroicon::OutlinedLockClosed,
            self::Terbit => Heroicon::OutlinedCheckBadge,
        };
    }
}
