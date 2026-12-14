<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Status nilai satu mapel-kelas per semester (SPEC §6.6: kunci nilai setelah final). */
enum StatusPenilaian: string implements HasColor, HasIcon, HasLabel
{
    case Draft = 'draft';
    case Final = 'final';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Final => 'Final (terkunci)',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'info',
            self::Final => 'success',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Draft => Heroicon::OutlinedPencilSquare,
            self::Final => Heroicon::OutlinedLockClosed,
        };
    }
}
