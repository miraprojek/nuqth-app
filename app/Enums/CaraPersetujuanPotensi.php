<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Bukti persetujuan wali untuk asesmen potensi (§B4). */
enum CaraPersetujuanPotensi: string implements HasLabel
{
    case Aplikasi = 'APLIKASI';
    case FormulirKertas = 'FORMULIR_KERTAS';

    public function getLabel(): string
    {
        return match ($this) {
            self::Aplikasi => 'Lewat Portal',
            self::FormulirKertas => 'Formulir kertas',
        };
    }
}
