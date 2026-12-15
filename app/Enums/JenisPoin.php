<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Jenis kategori poin: pelanggaran (minus) atau prestasi (poin plus). Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum JenisPoin: string implements HasColor, HasIcon, HasLabel
{
    case Pelanggaran = 'pelanggaran';
    case Prestasi = 'prestasi';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pelanggaran => 'Pelanggaran',
            self::Prestasi => 'Prestasi (poin plus)',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pelanggaran => 'danger',
            self::Prestasi => 'success',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Pelanggaran => Heroicon::OutlinedMinusCircle,
            self::Prestasi => Heroicon::OutlinedPlusCircle,
        };
    }
}
