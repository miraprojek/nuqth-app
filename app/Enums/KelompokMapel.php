<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Kelompok mata pelajaran (SPEC §6.1). */
enum KelompokMapel: string implements HasLabel
{
    case Diniyah = 'diniyah';
    case Umum = 'umum';
    case MuatanLokal = 'muatan_lokal';
    case Kejuruan = 'kejuruan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Diniyah => 'Diniyah',
            self::Umum => 'Umum',
            self::MuatanLokal => 'Muatan lokal',
            self::Kejuruan => 'Kejuruan',
        };
    }
}
