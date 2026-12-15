<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum JenisPerangkat: string implements HasLabel
{
    case Kiosk = 'kiosk';
    case PembacaRfid = 'pembaca_rfid';

    public function getLabel(): string
    {
        return match ($this) {
            self::Kiosk => 'Tablet kiosk (wajah + kartu)',
            self::PembacaRfid => 'Pembaca kartu RFID',
        };
    }
}
