<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Jenis kelamin (SPEC §7.2). */
enum JenisKelamin: string implements HasLabel
{
    case L = 'L';
    case P = 'P';

    public function getLabel(): string
    {
        return match ($this) {
            self::L => 'Laki-laki',
            self::P => 'Perempuan',
        };
    }
}
