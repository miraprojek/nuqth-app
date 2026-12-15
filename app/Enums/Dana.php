<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Klasifikasi dana ISAK 35: tanpa pembatasan / dengan pembatasan dari pemberi sumber daya. */
enum Dana: string implements HasLabel
{
    case TanpaPembatasan = 'tanpa_pembatasan';
    case DenganPembatasan = 'dengan_pembatasan';

    public function getLabel(): string
    {
        return match ($this) {
            self::TanpaPembatasan => 'Tanpa pembatasan',
            self::DenganPembatasan => 'Dengan pembatasan',
        };
    }
}
