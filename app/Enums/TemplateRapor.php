<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Template rapor per unit (SPEC §6.6). Rapor tahfidz menyusul di Fase 5 (butuh setoran hafalan). */
enum TemplateRapor: string implements HasLabel
{
    case Nasional = 'nasional';
    case Diniyah = 'diniyah';

    public function getLabel(): string
    {
        return match ($this) {
            self::Nasional => 'Kurikulum nasional',
            self::Diniyah => 'Diniyah (bisa Arab/RTL)',
        };
    }
}
