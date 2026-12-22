<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/** Alur pengajuan ijazah pondok (Tahap 12D-2). Persetujuan pimpinan langsung menerbitkan. */
enum StatusPengajuanIjazah: string implements HasColor, HasIcon, HasLabel
{
    case Diajukan = 'diajukan';
    case Terverifikasi = 'terverifikasi';
    case Terbit = 'terbit';
    case Ditolak = 'ditolak';

    public function getLabel(): string
    {
        return match ($this) {
            self::Diajukan => 'Diajukan',
            self::Terverifikasi => 'Terverifikasi',
            self::Terbit => 'Terbit',
            self::Ditolak => 'Ditolak',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Diajukan => 'warning',
            self::Terverifikasi => 'info',
            self::Terbit => 'success',
            self::Ditolak => 'danger',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Diajukan => 'heroicon-m-clock',
            self::Terverifikasi => 'heroicon-m-shield-check',
            self::Terbit => 'heroicon-m-check-circle',
            self::Ditolak => 'heroicon-m-x-circle',
        };
    }

    public function berjalan(): bool
    {
        return $this === self::Diajukan || $this === self::Terverifikasi;
    }
}
