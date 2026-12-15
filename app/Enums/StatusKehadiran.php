<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Status kehadiran santri per hari/sesi (SPEC §6.4). */
enum StatusKehadiran: string implements HasColor, HasIcon, HasLabel
{
    case Hadir = 'hadir';
    case Sakit = 'sakit';
    case Izin = 'izin';
    case Alpa = 'alpa';
    case Dispensasi = 'dispensasi';

    public function getLabel(): string
    {
        return match ($this) {
            self::Hadir => 'Hadir',
            self::Sakit => 'Sakit',
            self::Izin => 'Izin',
            self::Alpa => 'Alpa',
            self::Dispensasi => 'Dispensasi',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Hadir => 'success',
            self::Sakit => 'info',
            self::Izin => 'warning',
            self::Alpa => 'danger',
            self::Dispensasi => 'gray',
        };
    }

    /** Ikon pendamping warna agar status terbaca tanpa membedakan warna (SPEC §15A.3 butir 3). */
    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Hadir => Heroicon::OutlinedCheckCircle,
            self::Sakit => Heroicon::OutlinedHeart,
            self::Izin => Heroicon::OutlinedDocumentText,
            self::Alpa => Heroicon::OutlinedXCircle,
            self::Dispensasi => Heroicon::OutlinedBriefcase,
        };
    }

    /** Huruf tombol di layar absen HP. */
    public function singkatan(): string
    {
        return match ($this) {
            self::Hadir => 'H',
            self::Sakit => 'S',
            self::Izin => 'I',
            self::Alpa => 'A',
            self::Dispensasi => 'D',
        };
    }

    /** Dispensasi (tugas/kegiatan resmi pondok) dihitung hadir di persentase (D-036). */
    public function dihitungHadir(): bool
    {
        return $this === self::Hadir || $this === self::Dispensasi;
    }
}
