<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Status transaksi kas & jurnal umum: transaksi besar menunggu persetujuan dulu (SPEC §9 butir 3). */
enum StatusTransaksi: string implements HasColor, HasIcon, HasLabel
{
    case MenungguPersetujuan = 'menunggu_persetujuan';
    case Posted = 'posted';
    case Ditolak = 'ditolak';
    case Batal = 'batal';

    public function getLabel(): string
    {
        return match ($this) {
            self::MenungguPersetujuan => 'Menunggu persetujuan',
            self::Posted => 'Terposting',
            self::Ditolak => 'Ditolak',
            self::Batal => 'Dibatalkan (void)',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::MenungguPersetujuan => 'warning',
            self::Posted => 'success',
            self::Ditolak => 'danger',
            self::Batal => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::MenungguPersetujuan => Heroicon::OutlinedClock,
            self::Posted => Heroicon::OutlinedCheckCircle,
            self::Ditolak => Heroicon::OutlinedXCircle,
            self::Batal => Heroicon::OutlinedNoSymbol,
        };
    }
}
