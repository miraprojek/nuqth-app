<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Jenis pemrosesan data anak yang butuh persetujuan wali (SPEC §14 UU PDP). */
enum JenisPersetujuanData: string implements HasLabel
{
    case Gps = 'gps';
    case Wajah = 'wajah';

    public function getLabel(): string
    {
        return match ($this) {
            self::Gps => 'Lokasi (GPS)',
            self::Wajah => 'Data wajah (biometrik)',
        };
    }
}
