<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Kelayakan peserta mengikuti event ujian (Tahap 12C-1). */
enum StatusKelayakan: string implements HasColor, HasIcon, HasLabel
{
    case Layak = 'layak';
    case Ditangguhkan = 'ditangguhkan';
    case Dispensasi = 'dispensasi';

    public function getLabel(): string
    {
        return match ($this) {
            self::Layak => 'Layak',
            self::Ditangguhkan => 'Ditangguhkan',
            self::Dispensasi => 'Dispensasi',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Layak => 'success',
            self::Ditangguhkan => 'danger',
            self::Dispensasi => 'warning',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Layak => Heroicon::OutlinedCheckCircle,
            self::Ditangguhkan => Heroicon::OutlinedNoSymbol,
            self::Dispensasi => Heroicon::OutlinedExclamationTriangle,
        };
    }

    public function bolehIkut(): bool
    {
        return $this !== self::Ditangguhkan;
    }
}
