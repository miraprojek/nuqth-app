<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Cara kehadiran dicatat (SPEC §7.3). RFID & wajah menyusul di Fase 3B. */
enum MetodeAbsen: string implements HasLabel
{
    case Manual = 'manual';
    case Qr = 'qr';
    case Rfid = 'rfid';
    case Wajah = 'wajah';

    public function getLabel(): string
    {
        return match ($this) {
            self::Manual => 'Manual',
            self::Qr => 'Pindai QR',
            self::Rfid => 'Kartu RFID',
            self::Wajah => 'Wajah',
        };
    }
}
