<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Bidang prestasi & talenta santri. Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum BidangPrestasi: string implements HasColor, HasIcon, HasLabel
{
    case Akademik = 'akademik';
    case Tahfidz = 'tahfidz';
    case Bahasa = 'bahasa';
    case Olahraga = 'olahraga';
    case Seni = 'seni';
    case Keagamaan = 'keagamaan';
    case Kepemimpinan = 'kepemimpinan';
    case Teknologi = 'teknologi';
    case Lainnya = 'lainnya';

    public function getLabel(): string
    {
        return match ($this) {
            self::Akademik => 'Akademik',
            self::Tahfidz => 'Tahfidz & Al-Qur\'an',
            self::Bahasa => 'Bahasa',
            self::Olahraga => 'Olahraga',
            self::Seni => 'Seni & budaya',
            self::Keagamaan => 'Keagamaan',
            self::Kepemimpinan => 'Kepemimpinan & organisasi',
            self::Teknologi => 'Sains & teknologi',
            self::Lainnya => 'Lainnya',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Akademik => 'info',
            self::Tahfidz => 'gold',
            self::Bahasa => 'info',
            self::Olahraga => 'success',
            self::Seni => 'primary',
            self::Keagamaan => 'primary',
            self::Kepemimpinan => 'primary',
            self::Teknologi => 'info',
            self::Lainnya => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Akademik => Heroicon::OutlinedAcademicCap,
            self::Tahfidz => Heroicon::OutlinedBookOpen,
            self::Bahasa => Heroicon::OutlinedLanguage,
            self::Olahraga => Heroicon::OutlinedTrophy,
            self::Seni => Heroicon::OutlinedMusicalNote,
            self::Keagamaan => Heroicon::OutlinedSparkles,
            self::Kepemimpinan => Heroicon::OutlinedFlag,
            self::Teknologi => Heroicon::OutlinedCpuChip,
            self::Lainnya => Heroicon::OutlinedEllipsisHorizontalCircle,
        };
    }
}
