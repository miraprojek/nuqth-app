<?php

namespace App\Enums;

use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum JenisKas: string implements HasIcon, HasLabel
{
    case Masuk = 'masuk';
    case Keluar = 'keluar';
    case Mutasi = 'mutasi';

    public function getLabel(): string
    {
        return match ($this) {
            self::Masuk => 'Kas masuk',
            self::Keluar => 'Kas keluar',
            self::Mutasi => 'Setor/tarik/pindah kas',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Masuk => Heroicon::OutlinedArrowDownTray,
            self::Keluar => Heroicon::OutlinedArrowUpTray,
            self::Mutasi => Heroicon::OutlinedArrowsRightLeft,
        };
    }
}
