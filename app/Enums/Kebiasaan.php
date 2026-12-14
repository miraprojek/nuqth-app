<?php

namespace App\Enums;

use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * Gerakan 7 Kebiasaan Anak Indonesia Hebat (Kemendikdasmen). Nilai = nama kolom di `kebiasaan_harian`.
 */
enum Kebiasaan: string implements HasIcon, HasLabel
{
    case BangunPagi = 'bangun_pagi';
    case Beribadah = 'beribadah';
    case Berolahraga = 'berolahraga';
    case MakanSehat = 'makan_sehat';
    case GemarBelajar = 'gemar_belajar';
    case Bermasyarakat = 'bermasyarakat';
    case TidurCepat = 'tidur_cepat';

    public function getLabel(): string
    {
        return match ($this) {
            self::BangunPagi => 'Bangun pagi',
            self::Beribadah => 'Beribadah',
            self::Berolahraga => 'Berolahraga',
            self::MakanSehat => 'Makan sehat & bergizi',
            self::GemarBelajar => 'Gemar belajar',
            self::Bermasyarakat => 'Bermasyarakat',
            self::TidurCepat => 'Tidur cepat',
        };
    }

    /** Label pendek untuk kolom tabel di HP. */
    public function singkat(): string
    {
        return match ($this) {
            self::BangunPagi => 'Bangun',
            self::Beribadah => 'Ibadah',
            self::Berolahraga => 'Olahraga',
            self::MakanSehat => 'Makan',
            self::GemarBelajar => 'Belajar',
            self::Bermasyarakat => 'Sosial',
            self::TidurCepat => 'Tidur',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::BangunPagi => Heroicon::OutlinedSun,
            self::Beribadah => Heroicon::OutlinedSparkles,
            self::Berolahraga => Heroicon::OutlinedBolt,
            self::MakanSehat => Heroicon::OutlinedCake,
            self::GemarBelajar => Heroicon::OutlinedBookOpen,
            self::Bermasyarakat => Heroicon::OutlinedUserGroup,
            self::TidurCepat => Heroicon::OutlinedMoon,
        };
    }

    /** @return list<string> */
    public static function kolom(): array
    {
        return array_map(fn (self $k): string => $k->value, self::cases());
    }
}
