<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Siklus event ujian (Tahap 12C-1, D-144): bergerak satu langkah maju/mundur; arsip bersifat final. */
enum StatusEvent: string implements HasColor, HasIcon, HasLabel
{
    case Draft = 'draft';
    case Persiapan = 'persiapan';
    case Berlangsung = 'berlangsung';
    case Koreksi = 'koreksi';
    case Selesai = 'selesai';
    case Arsip = 'arsip';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Persiapan => 'Persiapan',
            self::Berlangsung => 'Berlangsung',
            self::Koreksi => 'Koreksi',
            self::Selesai => 'Selesai',
            self::Arsip => 'Arsip',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft, self::Arsip => 'gray',
            self::Persiapan => 'info',
            self::Berlangsung, self::Koreksi => 'warning',
            self::Selesai => 'success',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Draft => Heroicon::OutlinedPencilSquare,
            self::Persiapan => Heroicon::OutlinedClipboardDocumentList,
            self::Berlangsung => Heroicon::OutlinedPlayCircle,
            self::Koreksi => Heroicon::OutlinedPencil,
            self::Selesai => Heroicon::OutlinedCheckCircle,
            self::Arsip => Heroicon::OutlinedArchiveBox,
        };
    }

    public function berikut(): ?self
    {
        return self::cases()[$this->langkah() + 1] ?? null;
    }

    public function sebelumnya(): ?self
    {
        return $this === self::Arsip ? null : (self::cases()[$this->langkah() - 1] ?? null);
    }

    public function langkah(): int
    {
        return (int) array_search($this, self::cases(), true);
    }

    /** Susunan event (jenis, rombel, ruang) masih boleh diubah. */
    public function bisaDisusun(): bool
    {
        return in_array($this, [self::Draft, self::Persiapan], true);
    }

    /** Kartu peserta masih berlaku. */
    public function kartuBerlaku(): bool
    {
        return in_array($this, [self::Persiapan, self::Berlangsung, self::Koreksi], true);
    }
}
