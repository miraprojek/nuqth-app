<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Status kehadiran santri per hari/sesi (SPEC §6.4). */
enum StatusKehadiran: string implements HasColor, HasLabel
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
