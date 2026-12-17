<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * Alur status pendaftar SPMB (SPEC §6.2): baru → (perbaikan ⇄) terverifikasi → diterima | cadangan | ditolak →
 * menjadi_santri (daftar ulang). Batal = mengundurkan diri / dibatalkan panitia.
 */
enum StatusPendaftar: string implements HasColor, HasIcon, HasLabel
{
    case Baru = 'baru';
    case Perbaikan = 'perbaikan';
    case Terverifikasi = 'terverifikasi';
    case Diterima = 'diterima';
    case Cadangan = 'cadangan';
    case Ditolak = 'ditolak';
    case MenjadiSantri = 'menjadi_santri';
    case Batal = 'batal';

    public function getLabel(): string
    {
        return match ($this) {
            self::Baru => 'Baru',
            self::Perbaikan => 'Perlu perbaikan',
            self::Terverifikasi => 'Terverifikasi',
            self::Diterima => 'Diterima',
            self::Cadangan => 'Cadangan',
            self::Ditolak => 'Tidak diterima',
            self::MenjadiSantri => 'Sudah daftar ulang',
            self::Batal => 'Batal',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Baru => 'warning',
            self::Perbaikan => 'warning',
            self::Terverifikasi => 'info',
            self::Diterima, self::MenjadiSantri => 'success',
            self::Cadangan => 'info',
            self::Ditolak, self::Batal => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Baru => Heroicon::OutlinedInboxArrowDown,
            self::Perbaikan => Heroicon::OutlinedExclamationTriangle,
            self::Terverifikasi => Heroicon::OutlinedShieldCheck,
            self::Diterima => Heroicon::OutlinedCheckBadge,
            self::Cadangan => Heroicon::OutlinedClock,
            self::Ditolak => Heroicon::OutlinedXCircle,
            self::MenjadiSantri => Heroicon::OutlinedAcademicCap,
            self::Batal => Heroicon::OutlinedNoSymbol,
        };
    }

    /** Jenis lencana <x-nq.status> untuk halaman publik (warna + simbol + teks). */
    public function lencana(): string
    {
        return match ($this) {
            self::Baru, self::Perbaikan => 'warn',
            self::Terverifikasi, self::Cadangan => 'info',
            self::Diterima, self::MenjadiSantri => 'ok',
            self::Ditolak, self::Batal => 'netral',
        };
    }

    /** Urutan tahapan untuk lini masa publik (0 = daftar … 3 = daftar ulang). */
    public function tahap(): int
    {
        return match ($this) {
            self::Baru, self::Perbaikan, self::Batal => 0,
            self::Terverifikasi => 1,
            self::Diterima, self::Cadangan, self::Ditolak => 2,
            self::MenjadiSantri => 3,
        };
    }
}
