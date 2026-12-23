<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Siapa yang mengisi angket potensi (Tahap 12E-1). Dibekukan dari instrumen ke sesi, lembar, dan hasil. */
enum RespondenPotensi: string implements HasLabel
{
    case Santri = 'SANTRI';
    case WaliSantri = 'WALI_SANTRI';
    case Guru = 'GURU';

    public function getLabel(): string
    {
        return match ($this) {
            self::Santri => istilah('santri'),
            self::WaliSantri => istilah('wali'),
            self::Guru => istilah('ustadz'),
        };
    }
}
