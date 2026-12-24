<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Hari jadwal (ISO-8601: 1 = Senin). */
enum Hari: int implements HasLabel
{
    case Senin = 1;
    case Selasa = 2;
    case Rabu = 3;
    case Kamis = 4;
    case Jumat = 5;
    case Sabtu = 6;
    case Ahad = 7;

    /** Nama hari dari parameter tool, tanpa peduli huruf besar. */
    public static function dariNama(string $nama): ?self
    {
        return array_find(self::cases(), fn (self $h): bool => strcasecmp($h->name, trim($nama)) === 0);
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Senin => 'Senin',
            self::Selasa => 'Selasa',
            self::Rabu => 'Rabu',
            self::Kamis => 'Kamis',
            self::Jumat => 'Jumat',
            self::Sabtu => 'Sabtu',
            self::Ahad => 'Ahad',
        };
    }
}
