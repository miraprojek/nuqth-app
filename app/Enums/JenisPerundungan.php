<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Bentuk perundungan yang dilaporkan. Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum JenisPerundungan: string implements HasColor, HasIcon, HasLabel
{
    case Fisik = 'fisik';
    case Verbal = 'verbal';
    case Sosial = 'sosial';
    case Siber = 'siber';
    case Seksual = 'seksual';
    case Lainnya = 'lainnya';

    public function getLabel(): string
    {
        return match ($this) {
            self::Fisik => 'Fisik (memukul, mendorong)',
            self::Verbal => 'Verbal (mengejek, mengancam)',
            self::Sosial => 'Sosial (mengucilkan)',
            self::Siber => 'Siber (lewat HP/internet)',
            self::Seksual => 'Seksual',
            self::Lainnya => 'Lainnya',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Fisik => 'danger',
            self::Verbal => 'warning',
            self::Sosial => 'warning',
            self::Siber => 'info',
            self::Seksual => 'danger',
            self::Lainnya => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Fisik => Heroicon::OutlinedHandRaised,
            self::Verbal => Heroicon::OutlinedChatBubbleLeftEllipsis,
            self::Sosial => Heroicon::OutlinedUserMinus,
            self::Siber => Heroicon::OutlinedDevicePhoneMobile,
            self::Seksual => Heroicon::OutlinedExclamationTriangle,
            self::Lainnya => Heroicon::OutlinedEllipsisHorizontalCircle,
        };
    }
}
