<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Cara pelaksanaan ujian (SPEC §6.5). */
enum ModeUjian: string implements HasLabel
{
    case Cbt = 'cbt';
    case Kertas = 'kertas';
    case Lisan = 'lisan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Cbt => 'CBT (komputer/HP)',
            self::Kertas => 'Kertas',
            self::Lisan => 'Lisan',
        };
    }
}
