<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum JenisIjazah: string implements HasLabel
{
    case Pondok = 'pondok';
    case Umum = 'umum';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pondok => 'Ijazah Pondok',
            self::Umum => 'Ijazah Umum (arsip scan)',
        };
    }
}
