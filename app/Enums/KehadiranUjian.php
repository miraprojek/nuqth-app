<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Kehadiran peserta pada ujian tulis dan lisan (Tahap 12C-2). */
enum KehadiranUjian: string implements HasLabel
{
    case Hadir = 'hadir';
    case Terlambat = 'terlambat';
    case Izin = 'izin';
    case Sakit = 'sakit';
    case Alpa = 'alpa';

    public function getLabel(): string
    {
        return match ($this) {
            self::Hadir => 'Hadir',
            self::Terlambat => 'Terlambat',
            self::Izin => 'Izin',
            self::Sakit => 'Sakit',
            self::Alpa => 'Tanpa keterangan',
        };
    }

    /** Jenis lencana `<x-nq.status>`. */
    public function lencana(): string
    {
        return match ($this) {
            self::Hadir => 'ok',
            self::Terlambat => 'warn',
            self::Izin, self::Sakit => 'info',
            self::Alpa => 'danger',
        };
    }

    public function ikutUjian(): bool
    {
        return in_array($this, [self::Hadir, self::Terlambat], true);
    }
}
