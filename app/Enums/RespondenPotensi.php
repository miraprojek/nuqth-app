<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Siapa yang mengisi angket potensi (Tahap 12E-1). Dibekukan dari instrumen ke sesi, lembar, dan hasil. */
enum RespondenPotensi: string implements HasLabel
{
    case Santri = 'SANTRI';
    case WaliSantri = 'WALI_SANTRI';
    case Guru = 'GURU';
    case WaliAsuh = 'WALI_ASUH'; // musyrif kamar atau wali kelas (EQ_WALI, 12E-2)

    /** Diisi staf lewat `/angket-guru`, bukan lewat Portal. */
    public function staf(): bool
    {
        return $this === self::Guru || $this === self::WaliAsuh;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Santri => istilah('santri'),
            self::WaliSantri => istilah('wali'),
            self::Guru => istilah('ustadz'),
            self::WaliAsuh => 'Wali Asuh / Wali Kelas',
        };
    }
}
