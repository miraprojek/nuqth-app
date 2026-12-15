<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum TujuanAbsenWajah: string implements HasLabel
{
    case Masuk = 'masuk';
    case Pulang = 'pulang';
    case Harian = 'harian';
    case Kedatangan = 'kedatangan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Masuk => 'Masuk',
            self::Pulang => 'Pulang',
            self::Harian => 'Absen harian',
            self::Kedatangan => 'Kedatangan',
        };
    }
}
