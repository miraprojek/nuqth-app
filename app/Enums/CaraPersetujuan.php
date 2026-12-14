<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Bagaimana persetujuan wali diperoleh (bukti untuk UU PDP). */
enum CaraPersetujuan: string implements HasLabel
{
    case FormulirKertas = 'formulir_kertas';
    case Portal = 'portal';
    case LisanTercatat = 'lisan_tercatat';

    public function getLabel(): string
    {
        return match ($this) {
            self::FormulirKertas => 'Formulir kertas bertanda tangan',
            self::Portal => 'Portal wali',
            self::LisanTercatat => 'Lisan/telepon (dicatat petugas)',
        };
    }
}
