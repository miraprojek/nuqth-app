<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * Kategori skor Rapor Pondok (SPEC §8.2): Baik ≥ 80, Perlu penguatan 60–79, Perlu perbaikan < 60.
 * Skor dibulatkan ke bilangan bulat terdekat sebelum dikategorikan (D-104). Selalu tampil dengan simbol + teks.
 */
enum KategoriMutu: string implements HasColor, HasIcon, HasLabel
{
    case Baik = 'baik';
    case Penguatan = 'penguatan';
    case Perbaikan = 'perbaikan';

    public const AMBANG_BAIK = 80;

    public const AMBANG_PENGUATAN = 60;

    public static function dariSkor(int|float $skor): self
    {
        $bulat = (int) round($skor);

        return match (true) {
            $bulat >= self::AMBANG_BAIK => self::Baik,
            $bulat >= self::AMBANG_PENGUATAN => self::Penguatan,
            default => self::Perbaikan,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Baik => 'Baik',
            self::Penguatan => 'Perlu penguatan',
            self::Perbaikan => 'Perlu perbaikan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Baik => 'success',
            self::Penguatan => 'warning',
            self::Perbaikan => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Baik => Heroicon::OutlinedCheckCircle,
            self::Penguatan => Heroicon::OutlinedExclamationTriangle,
            self::Perbaikan => Heroicon::OutlinedExclamationCircle,
        };
    }

    /** Lampu lalu lintas yang setara. */
    public function lampu(): Lampu
    {
        return match ($this) {
            self::Baik => Lampu::Hijau,
            self::Penguatan => Lampu::Kuning,
            self::Perbaikan => Lampu::Merah,
        };
    }

    /** Jenis lencana <x-nq.status>. */
    public function jenis(): string
    {
        return $this->lampu()->jenis();
    }

    /** Simbol teks yang terbaca tanpa warna. */
    public function simbol(): string
    {
        return $this->lampu()->simbol();
    }
}
